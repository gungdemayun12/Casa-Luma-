<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\ShiftSwap;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * Verifies role-based access control across all five PRD roles and key
 * business constraints (PRD 5.3, 7.5.4, 7.12).
 */
class RoleMatrixTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public function test_manager_cannot_access_audit_settings_payroll_or_org_mutations(): void
    {
        $this->actingAsVerified($this->managerUser);

        $this->get('/audit')->assertForbidden();
        $this->get('/audit/export')->assertForbidden();
        $this->get('/settings/system')->assertForbidden();
        $this->get('/payroll')->assertForbidden();
        $this->get('/reports/export')->assertForbidden();
        $this->post('/locations', [
            'name' => 'Cabang Baru',
            'radius_m' => 100,
            'mode' => 'gps_only',
        ])->assertForbidden();

        // Allowed areas for manager
        $this->get('/dashboard')->assertOk();
        $this->get('/employees')->assertOk();
        $this->get('/attendance')->assertOk();
        $this->get('/schedules')->assertOk();
        $this->get('/reports')->assertOk();
        $this->get('/organization')->assertOk();
        $this->get('/locations')->assertOk();
        $this->get('/shifts')->assertOk();
    }

    public function test_auditor_has_read_only_access_and_cannot_use_mobile_punch_or_exports(): void
    {
        $this->actingAsVerified($this->auditorUser);

        // Allowed read-only endpoints
        $this->get('/dashboard')->assertOk();
        $this->get('/employees')->assertOk();
        $this->get('/attendance')->assertOk();
        $this->get('/schedules')->assertOk();
        $this->get('/reports')->assertOk();
        $this->get('/payroll')->assertOk();
        $this->get('/audit')->assertOk();
        $this->get('/organization')->assertOk();
        $this->get('/locations')->assertOk();
        $this->get('/shifts')->assertOk();

        // Forbidden mutations, exports, settings, and self-attendance/mobile punch
        $this->get('/m')->assertForbidden();
        $this->postJson('/m/api/device', ['name' => 'HP Auditor'])->assertForbidden();
        $this->get('/devices')->assertForbidden();
        $this->get('/settings/system')->assertForbidden();
        $this->get('/reports/export')->assertForbidden();
        $this->post('/period-locks', ['period' => '2026-03'])->assertForbidden();
        $this->post('/payroll', ['period' => '2026-03'])->assertForbidden();
        $this->post('/organization/departments', ['code' => 'NEW', 'name' => 'Baru'])->assertForbidden();
    }

    public function test_hr_admin_cannot_manage_roles_unlock_periods_or_submit_self_requests(): void
    {
        $this->actingAsVerified($this->hrUser);

        // HR runs operations; the audit trail is a super-admin/auditor control.
        $this->get('/settings/system')->assertForbidden();
        $this->get('/payroll')->assertOk();
        $this->get('/audit')->assertForbidden();

        $roleId = $this->employeeUser->roles()->firstOrFail()->id;
        $this->put("/settings/roles/{$roleId}", ['permissions' => ['dashboard.view']])->assertForbidden();
        $this->post('/period-locks/unlock', ['period' => '2026-03', 'reason' => 'Alasan uji buka kunci.'])->assertForbidden();
    }

    public function test_super_admin_has_full_admin_access_including_roles_and_audit(): void
    {
        $this->actingAsVerified($this->superAdminUser);

        $this->get('/dashboard')->assertOk();
        $this->get('/settings/system')->assertOk();
        $this->get('/payroll')->assertOk();
        $this->get('/audit')->assertOk();
        $this->get('/employees')->assertOk();
        $this->get('/reports')->assertOk();
    }

    public function test_employee_only_sees_self_and_cannot_access_admin_pages(): void
    {
        $this->actingAsVerified($this->employeeUser);

        $this->get('/dashboard')->assertOk();
        $this->get('/attendance/mine')->assertOk();
        $this->get('/corrections')->assertOk();
        $this->get('/leave')->assertOk();
        $this->get('/overtime')->assertOk();
        $this->get('/shift-swaps')->assertOk();
        $this->get('/m')->assertOk();

        $this->get('/organization')->assertForbidden();
        $this->get('/locations')->assertForbidden();
        $this->get('/reports')->assertForbidden();
        $this->get('/payroll')->assertForbidden();
        $this->get('/audit')->assertForbidden();
        $this->get('/settings/system')->assertForbidden();
        $this->get('/employees/create')->assertForbidden();
    }

    public function test_shift_swap_enforces_same_department_and_24_hour_notice(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-10 09:00:00', CompanyTime::timezone()));

        $otherDepartment = Department::query()->create([
            'company_id' => $this->company->id,
            'code' => 'FIN',
            'name' => 'Keuangan',
        ]);
        [, $otherDeptEmployee] = $this->makeEmployee('EMP-099', 'Rekan Keuangan', 'fin@hadir.test', 'employee');
        $otherDeptEmployee->update(['department_id' => $otherDepartment->id]);

        // Published shift starting in 23 hours -> rejected automatically
        $soonDate = '2026-03-11';
        $mySoon = $this->makeSchedule($this->employee, $soonDate, status: 'published');
        $teammateSoon = $this->makeSchedule($this->teammate, $soonDate, status: 'published');

        $this->actingAsVerified($this->employeeUser)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $mySoon->id,
                'partner_schedule_id' => $teammateSoon->id,
                'reason' => 'Ingin bertukar shift dengan rekan.',
            ])
            ->assertSessionHasErrors('requester_schedule_id');

        // Different department >= 24h away -> rejected
        $laterDate = '2026-03-15';
        $myLater = $this->makeSchedule($this->employee, $laterDate, status: 'published');
        $otherDeptLater = $this->makeSchedule($otherDeptEmployee, $laterDate, status: 'published');

        $this->actingAsVerified($this->employeeUser)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $myLater->id,
                'partner_schedule_id' => $otherDeptLater->id,
                'reason' => 'Ingin bertukar shift beda departemen.',
            ])
            ->assertSessionHasErrors('partner_schedule_id');

        // Same department >= 24h away -> accepted
        $teammateLater = $this->makeSchedule($this->teammate, $laterDate, status: 'published');
        $this->actingAsVerified($this->employeeUser)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $myLater->id,
                'partner_schedule_id' => $teammateLater->id,
                'reason' => 'Tukar shift untuk keperluan keluarga.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ShiftSwap::query()->count());
    }

    public function test_work_location_radius_is_bounded_between_25_and_1000_meters(): void
    {
        $this->actingAsVerified($this->hrUser);

        $this->post('/locations', [
            'name' => 'Terlalu Kecil',
            'radius_m' => 15,
            'mode' => 'gps_only',
        ])->assertSessionHasErrors('radius_m');

        $this->post('/locations', [
            'name' => 'Terlalu Besar',
            'radius_m' => 1500,
            'mode' => 'gps_only',
        ])->assertSessionHasErrors('radius_m');

        $this->post('/locations', [
            'name' => 'Cabang Valid',
            'radius_m' => 75,
            'mode' => 'gps_only',
        ])->assertSessionHasNoErrors();
    }

    public function test_audit_log_hash_chain_verifies_empty_and_non_empty_payloads(): void
    {
        AuditLog::record('audit.first', $this->employee, [], ['note' => 'uji']);
        AuditLog::record('audit.second', null, ['before' => 1], []);

        $this->assertTrue(AuditLog::verifyChain());

        $this->actingAsVerified($this->superAdminUser)
            ->post('/audit/verify')
            ->assertSessionHas('success');
    }

    public function test_sensitive_actions_require_recent_password_confirmation(): void
    {
        $this->actingAs($this->superAdminUser)->withSession(['mfa_verified' => true]);

        $this->post('/period-locks/unlock', ['period' => '2026-03', 'reason' => 'Alasan buka kunci.'])
            ->assertRedirect(route('password.confirm'));

        $roleId = $this->employeeUser->roles()->firstOrFail()->id;
        $this->put("/settings/roles/{$roleId}", ['permissions' => ['dashboard.view']])
            ->assertRedirect(route('password.confirm'));
    }

    public function test_employee_can_save_privacy_consent_and_leave_approval_sets_flash(): void
    {
        $this->actingAsVerified($this->employeeUser)
            ->postJson('/m/api/consent', ['accepted' => true])
            ->assertOk()
            ->assertJsonPath('accepted', true);

        $type = LeaveType::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Cuti Tahunan',
            'is_paid' => true,
            'is_active' => true,
        ]);

        $date = CompanyTime::today()->addYear()->startOfYear()->addDays(5)->toDateString();
        $this->actingAsVerified($this->employeeUser)
            ->post('/leave', [
                'leave_type_id' => $type->id,
                'start_date' => $date,
                'end_date' => $date,
                'reason' => 'Keperluan keluarga mendadak selama satu hari.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leave = LeaveRequest::query()->latest('id')->firstOrFail();

        $this->actingAsVerified($this->employeeUser)
            ->get('/leave')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('requests.data.0.id', $leave->id));

        $this->actingAsVerified($this->superAdminUser)
            ->get('/leave')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('requests.data.0.id', $leave->id));

        $this->actingAsVerified($this->managerUser)
            ->post("/leave/{$leave->id}/approve", ['note' => 'Disetujui'])
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_excel_and_pdf_exports_stream_cleanly(): void
    {
        $this->actingAsVerified($this->hrUser)
            ->get('/reports/export?type=summary&format=excel')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.ms-excel; charset=UTF-8');

        $this->actingAsVerified($this->hrUser)
            ->get('/reports/export?type=summary&format=pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAsVerified($this->auditorUser)
            ->get('/audit/export?format=excel')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.ms-excel; charset=UTF-8');

        $this->actingAsVerified($this->superAdminUser)
            ->get('/notifications')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('notifications/index'));
    }
}
