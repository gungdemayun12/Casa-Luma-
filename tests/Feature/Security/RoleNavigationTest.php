<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * Stage 3: menu parity, page-level permissions and read-only roles.
 *
 * These tests assert what each seeded role may open directly by URL, which is
 * what actually protects the data. Menu visibility is presentation only.
 */
class RoleNavigationTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public function test_access_matrix_is_a_super_admin_only_screen(): void
    {
        // "Hak akses" is role administration, so only the super admin may open it.
        $this->actingAsVerified($this->superAdminUser)
            ->get('/settings/access')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/access')
                ->has('roles', 5)
                ->has('roles.0.permissions'));

        foreach ([$this->hrUser, $this->managerUser, $this->employeeUser, $this->auditorUser] as $user) {
            $this->actingAsVerified($user)->get('/settings/access')->assertForbidden();
        }
    }

    /**
     * The sidebar may only offer menus the role can actually open. Each entry
     * below maps a role to the menus it must NOT see, derived from the seeded
     * permission matrix; every listed URL is also asserted to be a 403.
     */
    public function test_sidebar_only_offers_menus_the_role_can_open(): void
    {
        $cases = [
            'hr' => [$this->hrUser, [
                '/settings/access' => 'role.manage',
                '/settings/system' => 'settings.manage',
                '/audit' => 'audit.view',
                '/attendance/mine' => 'attendance.view.self',
            ]],
            'manager' => [$this->managerUser, [
                '/settings/access' => 'role.manage',
                '/settings/system' => 'settings.manage',
                '/audit' => 'audit.view',
                '/payroll' => 'payroll.view',
            ]],
            'employee' => [$this->employeeUser, [
                '/settings/access' => 'role.manage',
                '/settings/system' => 'settings.manage',
                '/audit' => 'audit.view',
                '/payroll' => 'payroll.view',
                '/attendance' => 'attendance.view.any',
                '/attendance/board' => 'attendance.view.any',
                '/employees' => 'employee.view.any',
            ]],
            'auditor' => [$this->auditorUser, [
                '/settings/access' => 'role.manage',
                '/settings/system' => 'settings.manage',
                '/devices' => 'device.view',
                '/attendance/mine' => 'attendance.view.self',
            ]],
        ];

        foreach ($cases as $role => [$user, $menus]) {
            $this->actingAsVerified($user);

            foreach ($menus as $url => $permission) {
                $this->assertFalse(
                    $user->can($permission),
                    "Seeded {$role} unexpectedly holds {$permission}, so the menu parity case is stale."
                );
                $this->get($url)->assertForbidden();
            }
        }
    }

    /**
     * The permission map shared with the browser must come from the same guard
     * the server authorizes with. Otherwise a role could be shown a menu for an
     * ability the server refuses (the original "Hak akses" bug).
     */
    public function test_shared_permission_map_never_advertises_a_blocked_ability(): void
    {
        $this->actingAsVerified($this->hrUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(function ($page) {
                $props = $page->toArray()['props'];
                $this->assertArrayNotHasKey('role.manage', $props['can']);
                $this->assertArrayNotHasKey('settings.manage', $props['can']);
                $this->assertArrayNotHasKey('audit.view', $props['can']);
                $this->assertNotContains('role.manage', $props['auth']['user']['permissions']);
            });

        $this->actingAsVerified($this->superAdminUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(function ($page) {
                $props = $page->toArray()['props'];
                $this->assertArrayHasKey('role.manage', $props['can']);
                $this->assertArrayHasKey('settings.manage', $props['can']);
            });

        // Roles without a linked employee profile are never offered self-service.
        foreach ([$this->superAdminUser, $this->hrUser] as $user) {
            $this->actingAsVerified($user)->get('/dashboard')
                ->assertOk()
                ->assertInertia(function ($page) {
                    $props = $page->toArray()['props'];
                    $this->assertArrayNotHasKey('attendance.view.self', $props['can']);
                });
        }
    }

    public function test_employee_only_reaches_self_service_attendance(): void
    {
        $this->actingAsVerified($this->employeeUser)->get('/attendance/mine')->assertOk();
        $this->actingAsVerified($this->employeeUser)->get('/attendance')->assertForbidden();
        $this->actingAsVerified($this->employeeUser)->get('/attendance/board')->assertForbidden();
        $this->actingAsVerified($this->employeeUser)->get('/employees')->assertForbidden();
        $this->actingAsVerified($this->employeeUser)->get('/payroll')->assertForbidden();
        $this->actingAsVerified($this->employeeUser)->get('/audit')->assertForbidden();
    }

    public function test_manager_reaches_team_screens_but_not_payroll_or_audit(): void
    {
        $this->actingAsVerified($this->managerUser)->get('/attendance')->assertOk();
        $this->actingAsVerified($this->managerUser)->get('/attendance/board')->assertOk();
        $this->actingAsVerified($this->managerUser)->get('/reports')->assertOk();
        $this->actingAsVerified($this->managerUser)->get('/payroll')->assertForbidden();
        $this->actingAsVerified($this->managerUser)->get('/audit')->assertForbidden();
        $this->actingAsVerified($this->managerUser)->get('/settings/system')->assertForbidden();
    }

    public function test_hr_reaches_operations_but_not_system_administration(): void
    {
        $this->actingAsVerified($this->hrUser)->get('/employees')->assertOk();
        $this->actingAsVerified($this->hrUser)->get('/payroll')->assertOk();
        $this->actingAsVerified($this->hrUser)->get('/settings/system')->assertForbidden();
        $this->actingAsVerified($this->hrUser)->get('/settings/access')->assertForbidden();
        $this->actingAsVerified($this->hrUser)->get('/audit')->assertForbidden();
    }

    public function test_auditor_is_read_only_across_screens(): void
    {
        $this->actingAsVerified($this->auditorUser)->get('/audit')->assertOk();
        $this->actingAsVerified($this->auditorUser)->get('/reports')->assertOk();
        $this->actingAsVerified($this->auditorUser)->get('/attendance/mine')->assertForbidden();
        $this->actingAsVerified($this->auditorUser)->get('/settings/system')->assertForbidden();
        $this->actingAsVerified($this->auditorUser)->post('/leave', [])->assertForbidden();
    }

    public function test_privileged_roles_without_employee_profile_cannot_use_self_service(): void
    {
        // Seeded HR/super admin accounts have no employee record linked.
        $this->actingAsVerified($this->hrUser)->get('/attendance/mine')->assertForbidden();
        $this->actingAsVerified($this->hrUser)->get('/m')->assertForbidden();
    }

    public function test_object_detail_requires_view_permission_not_only_scope(): void
    {
        // A role with employee scope but without the directory permission must not
        // read an employee detail page through a direct URL.
        $user = $this->makeUser('scope.only@example.com', 'employee');
        $user->syncPermissions(['dashboard.view', 'attendance.view.self']);

        $this->actingAsVerified($user)->get("/employees/{$this->employee->id}")->assertForbidden();
    }
}
