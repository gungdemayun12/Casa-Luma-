<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\User;
use App\Policies\EmployeePolicy;
use App\Policies\SchedulePolicy;
use App\Policies\ShiftSwapPolicy;
use App\Support\Time\CompanyTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * Stage 3 part A: authorization hardening.
 *
 * Each test reproduces a confirmed finding from
 * docs/AUDIT-KRUSIAL-2026-12-06.md and proves the fix, while asserting that the
 * intended single-company business rules and per-role authorities survive.
 */
class AuthorizationHardeningTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    // ---------------------------------------------------------------- payslip

    public function test_payslip_enforces_company_scope_through_the_policy(): void
    {
        $run = $this->makePayrollRun($this->employee, 'draft');

        $foreignCompany = Company::query()->create(['name' => 'PT Lain', 'timezone' => 'Asia/Makassar']);
        $foreignRun = PayrollRun::query()->create([
            'company_id' => $foreignCompany->id,
            'period' => '2026-03',
            'status' => 'approved',
            'created_by' => $this->hrUser->id,
            'revision' => 1,
        ]);
        $foreignEmployee = Employee::query()->create([
            'company_id' => $foreignCompany->id,
            'employee_code' => 'EXT-001',
            'name' => 'Karyawan Asing',
            'email' => 'ext@example.test',
            'join_date' => '2024-01-01',
            'status' => 'active',
        ]);
        PayrollItem::query()->create([
            'payroll_run_id' => $foreignRun->id,
            'employee_id' => $foreignEmployee->id,
            'gross' => 1000,
            'deductions' => 0,
            'net' => 1000,
        ]);

        // payroll.view alone must not cross the company boundary.
        $this->actingAsVerified($this->hrUser)
            ->get("/payroll/{$foreignRun->id}/payslip/{$foreignEmployee->id}")
            ->assertForbidden();

        $this->assertFalse($this->hrUser->can('payslip', [$foreignRun, $foreignEmployee->id]));
        $this->assertTrue($this->hrUser->can('payslip', [$run, $this->employee->id]));
    }

    public function test_self_payslip_is_blocked_until_the_run_is_released(): void
    {
        $draft = $this->makePayrollRun($this->employee, 'draft');
        $pending = $this->makePayrollRun($this->employee, 'pending', period: '2026-04');

        foreach ([$draft, $pending] as $run) {
            $this->actingAsVerified($this->employeeUser)
                ->get("/payroll/{$run->id}/payslip/{$this->employee->id}")
                ->assertForbidden();
        }

        $draft->update(['status' => 'approved']);

        $this->actingAsVerified($this->employeeUser)
            ->get("/payroll/{$draft->id}/payslip/{$this->employee->id}")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_hr_may_preview_a_draft_payslip_as_payroll_preparation(): void
    {
        $draft = $this->makePayrollRun($this->employee, 'draft');

        $this->actingAsVerified($this->hrUser)
            ->get("/payroll/{$draft->id}/payslip/{$this->employee->id}")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // A plain employee still may not read a draft, even their own.
        $this->actingAsVerified($this->employeeUser)
            ->get("/payroll/{$draft->id}/payslip/{$this->employee->id}")
            ->assertForbidden();
    }

    // --------------------------------------------------------- schedule bulk

    public function test_manager_bulk_overwrite_cannot_touch_published_schedules(): void
    {
        $date = '2026-03-16';
        $otherShift = $this->makeShift('Sore');

        $published = $this->makeSchedule($this->teammate, $date, $this->shift, status: 'published');

        $this->actingAsVerified($this->managerUser)
            ->post('/schedules', [
                'employee_ids' => [$this->teammate->id],
                'start_date' => $date,
                'end_date' => $date,
                'shift_id' => $otherShift->id,
                'work_location_id' => $this->location->id,
                'overwrite' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $published->fresh();
        $this->assertSame($this->shift->id, $fresh->shift_id, 'Published shift must not be overwritten by schedule.manage.');
        $this->assertSame('published', $fresh->status);
        $this->assertNotNull($fresh->published_at);
        $this->assertNotNull($fresh->published_by);
    }

    public function test_hr_bulk_overwrite_keeps_the_publication_state(): void
    {
        $date = '2026-03-17';
        $otherShift = $this->makeShift('Sore');
        $published = $this->makeSchedule($this->employee, $date, $this->shift, status: 'published');
        $originalPublishedAt = $published->published_at;
        $originalPublishedBy = $published->published_by;

        $this->actingAsVerified($this->hrUser)
            ->post('/schedules', [
                'employee_ids' => [$this->employee->id],
                'start_date' => $date,
                'end_date' => $date,
                'shift_id' => $otherShift->id,
                'work_location_id' => $this->location->id,
                'overwrite' => true,
            ])
            ->assertRedirect();

        $fresh = $published->fresh();
        $this->assertSame($otherShift->id, $fresh->shift_id, 'HR with schedule.publish may replace the shift.');
        $this->assertSame('published', $fresh->status, 'Overwrite must not demote a published schedule to draft.');
        $this->assertEquals($originalPublishedAt, $fresh->published_at);
        $this->assertSame($originalPublishedBy, $fresh->published_by);
    }

    public function test_single_schedule_update_never_demotes_a_published_schedule(): void
    {
        $published = $this->makeSchedule($this->employee, '2026-03-21', $this->shift, status: 'published');
        $publishedAt = $published->published_at;
        $publishedBy = $published->published_by;
        $otherShift = $this->makeShift('Sore');

        $this->actingAsVerified($this->hrUser)
            ->put("/schedules/{$published->id}", [
                'shift_id' => $otherShift->id,
                'work_location_id' => $this->location->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $published->fresh();
        $this->assertSame($otherShift->id, $fresh->shift_id);
        $this->assertSame('published', $fresh->status);
        $this->assertEquals($publishedAt, $fresh->published_at);
        $this->assertSame($publishedBy, $fresh->published_by);
    }

    public function test_bulk_overwrite_still_updates_draft_schedules(): void
    {
        $date = '2026-03-18';
        $otherShift = $this->makeShift('Sore');
        $draft = $this->makeSchedule($this->employee, $date, $this->shift, status: 'draft');

        $this->actingAsVerified($this->managerUser)
            ->post('/schedules', [
                'employee_ids' => [$this->employee->id],
                'start_date' => $date,
                'end_date' => $date,
                'shift_id' => $otherShift->id,
                'work_location_id' => $this->location->id,
                'overwrite' => true,
            ])
            ->assertRedirect();

        $this->assertSame($otherShift->id, $draft->fresh()->shift_id);
        $this->assertSame('draft', $draft->fresh()->status);
    }

    // ------------------------------------------------------- schedule policy

    public function test_schedule_policy_uses_one_company_and_team_scope_that_fails_closed(): void
    {
        $policy = new SchedulePolicy;

        $teamSchedule = $this->makeSchedule($this->teammate, '2026-03-19');
        $ownSchedule = $this->makeSchedule($this->manager, '2026-03-19');
        $outsiderSchedule = $this->makeSchedule($this->outsider, '2026-03-19');

        // Team scope: own record and direct reports only.
        $this->assertTrue($policy->update($this->managerUser, $teamSchedule));
        $this->assertTrue($policy->update($this->managerUser, $ownSchedule));
        $this->assertFalse($policy->update($this->managerUser, $outsiderSchedule));

        // A schedule bound to another company is never updatable/deletable.
        $foreign = $this->foreignSchedule('2026-03-19');
        $this->assertFalse($policy->update($this->hrUser, $foreign));
        $this->assertFalse($policy->delete($this->superAdminUser, $foreign));
        $this->assertFalse($policy->update($this->managerUser, $foreign));

        // Update and delete share the exact same rule.
        foreach ([$teamSchedule, $ownSchedule, $outsiderSchedule, $foreign] as $schedule) {
            $this->assertSame(
                $policy->update($this->managerUser, $schedule),
                $policy->delete($this->managerUser, $schedule),
            );
        }
    }

    public function test_schedule_policy_denies_managers_without_an_employee_profile(): void
    {
        $policy = new SchedulePolicy;
        $schedule = $this->makeSchedule($this->teammate, '2026-03-20');

        // A manager-role account with no employee profile used to fall through
        // to "allowed"; it must now fail closed.
        $orphan = $this->makeUser('orphan-manager@hadir.test', 'manager');
        $orphan->syncRoles(['manager']);

        $this->assertFalse($policy->update($orphan, $schedule));
        $this->assertFalse($policy->delete($orphan, $schedule));
    }

    public function test_schedule_endpoints_reject_foreign_schedule_mutations(): void
    {
        $this->travelTo(CompanyTime::at('2026-03-10', '09:00:00'));

        $foreign = $this->foreignSchedule('2026-03-25');

        $this->actingAsVerified($this->hrUser)
            ->put("/schedules/{$foreign->id}", ['shift_id' => $this->shift->id, 'work_location_id' => $this->location->id])
            ->assertForbidden();

        $this->actingAsVerified($this->hrUser)
            ->delete("/schedules/{$foreign->id}")
            ->assertForbidden();

        $this->assertSame(
            [$foreign->shift_id],
            Schedule::query()->whereKey($foreign->id)->pluck('shift_id')->all(),
            'A foreign schedule must be left untouched.',
        );

        $this->actingAsVerified($this->managerUser)
            ->put("/schedules/{$this->makeSchedule($this->outsider, '2026-03-25')->id}", [
                'shift_id' => $this->shift->id,
                'work_location_id' => $this->location->id,
            ])
            ->assertForbidden();
    }

    // ----------------------------------------------------------- shift swap

    public function test_shift_swap_requires_company_and_publication_on_both_sides(): void
    {
        $this->travelTo(CompanyTime::at('2026-03-10', '09:00:00'));

        $date = '2026-03-20';
        $otherShift = $this->makeShift('Sore');

        // Draft pair is rejected: a swap must not publish unpublished schedules.
        $myDraft = $this->makeSchedule($this->employee, $date, $this->shift, status: 'draft');
        $partnerPublished = $this->makeSchedule($this->teammate, $date, $otherShift, status: 'published');

        $this->actingAsVerified($this->employeeUser)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $myDraft->id,
                'partner_schedule_id' => $partnerPublished->id,
                'reason' => 'Menukar shift untuk keperluan keluarga.',
            ])
            ->assertSessionHasErrors('partner_schedule_id');

        // Cross-company partner schedule is rejected even without a department.
        $foreignCompany = Company::query()->create(['name' => 'PT Lain', 'timezone' => 'Asia/Makassar']);
        $foreignEmployee = Employee::query()->create([
            'company_id' => $foreignCompany->id,
            'department_id' => null,
            'employee_code' => 'EXT-002',
            'name' => 'Rekan Asing',
            'email' => 'ext2@example.test',
            'join_date' => '2024-01-01',
            'status' => 'active',
        ]);
        $foreignSchedule = Schedule::query()->create([
            'company_id' => $foreignCompany->id,
            'employee_id' => $foreignEmployee->id,
            'shift_id' => $otherShift->id,
            'work_date' => $date,
            'status' => 'published',
        ]);

        $mine = $this->makeSchedule($this->employee, '2026-03-21', $this->shift, status: 'published');

        $this->actingAsVerified($this->employeeUser)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $mine->id,
                'partner_schedule_id' => $foreignSchedule->id,
                'reason' => 'Menukar shift lintas perusahaan.',
            ])
            ->assertSessionHasErrors('partner_schedule_id');

        $this->assertSame(0, ShiftSwap::query()->count());
    }

    public function test_shift_swap_approval_requires_publication_authority(): void
    {
        $swap = $this->makePendingApprovalSwap('2026-03-23');

        // shift_swap.approve alone is not enough: approving republishes both
        // schedules, so schedule.publish is required too.
        $approverWithoutPublish = $this->makeCustomApprover('swap-approver-only', [
            'shift_swap.view', 'shift_swap.approve', 'schedule.view', 'schedule.manage', 'employee.view.any',
        ]);

        $this->assertFalse((new ShiftSwapPolicy)->approve($approverWithoutPublish, $swap));

        $this->actingAsVerified($approverWithoutPublish)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertForbidden();

        $this->assertSame('pending_approval', $swap->fresh()->status);

        $approverWithoutApprove = $this->makeCustomApprover('publisher-only', [
            'schedule.publish', 'schedule.view', 'employee.view.any',
        ]);

        $this->assertTrue($approverWithoutApprove->can('schedule.publish'));
        $this->assertFalse($approverWithoutApprove->can('shift_swap.approve'));
        $this->assertFalse((new ShiftSwapPolicy)->approve($approverWithoutApprove, $swap));

        // With both authorities the swap can finally be approved.
        $fullApprover = $this->makeCustomApprover('swap-publisher', [
            'shift_swap.view', 'shift_swap.approve', 'schedule.publish', 'schedule.view', 'employee.view.any',
        ]);

        $this->actingAsVerified($fullApprover)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $swap->fresh()->status);
    }

    public function test_shift_swap_approval_needs_a_foreign_company_pair_is_denied_by_policy(): void
    {
        $swap = $this->makePendingApprovalSwap('2026-03-24');
        $foreign = $this->foreignSchedule('2026-03-24');
        $swap->update(['partner_schedule_id' => $foreign->id]);

        $swap = $swap->fresh();
        $this->assertFalse((new ShiftSwapPolicy)->approve($this->superAdminUser, $swap));
        $this->assertFalse((new ShiftSwapPolicy)->reject($this->superAdminUser, $swap));

        $this->actingAsVerified($this->superAdminUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertForbidden();

        $this->assertSame('pending_approval', $swap->fresh()->status);
    }

    public function test_rejecting_an_already_approved_swap_is_refused(): void
    {
        $swap = $this->makePendingApprovalSwap('2026-03-26');

        $this->actingAsVerified($this->superAdminUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $swap->fresh()->status);

        $this->actingAsVerified($this->superAdminUser)
            ->post("/shift-swaps/{$swap->id}/reject", ['rejection_note' => 'Ditolak setelah disetujui.'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $fresh = $swap->fresh();
        $this->assertSame('approved', $fresh->status, 'An approved swap must not be flipped to rejected.');
        $this->assertNull($fresh->rejection_note);
    }

    // ------------------------------------------------- duplicate detection

    public function test_shift_swap_duplicate_detection_covers_both_orientations(): void
    {
        $this->travelTo(CompanyTime::at('2026-03-10', '09:00:00'));

        $date = '2026-03-27';
        $otherShift = $this->makeShift('Sore');

        $mine = $this->makeSchedule($this->employee, $date, $this->shift, status: 'published');
        $theirs = $this->makeSchedule($this->teammate, $date, $otherShift, status: 'published');

        $this->actingAsVerified($this->employeeUser)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $mine->id,
                'partner_schedule_id' => $theirs->id,
                'reason' => 'Tukar shift pertama untuk keluarga.',
            ])
            ->assertSessionHasNoErrors();

        $first = ShiftSwap::query()->sole();

        // Opposite orientation B->A must be caught. The teammate account is
        // reused so no extra role is granted.
        $this->actingAsVerified($this->teammate->user)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $theirs->id,
                'partner_schedule_id' => $mine->id,
                'reason' => 'Tukar shift kedua arah sebaliknya.',
            ])
            ->assertSessionHasErrors('requester_schedule_id');

        // A third swap sharing only one side must be caught as well.
        $third = $this->makeSchedule($this->outsider, $date, $this->shift, status: 'published');

        $this->actingAsVerified($this->employeeUser)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $mine->id,
                'partner_schedule_id' => $third->id,
                'reason' => 'Tukar shift dengan rekan lain tanggal sama.',
            ])
            ->assertSessionHasErrors('requester_schedule_id');

        $this->assertSame(1, ShiftSwap::query()->count());
        $this->assertSame($first->id, ShiftSwap::query()->sole()->id);
    }

    // ------------------------------------------------------ concurrency races

    public function test_concurrent_shift_swap_approval_applies_the_exchange_only_once(): void
    {
        $swap = $this->makePendingApprovalSwap('2026-03-30');
        $mineShift = $swap->requesterSchedule->shift_id;
        $theirsShift = $swap->partnerSchedule->shift_id;

        $first = $this->actingAsVerified($this->superAdminUser)
            ->post("/shift-swaps/{$swap->id}/approve");
        $first->assertSessionHas('success');

        // A second reviewer acting on the stale screen must not swap back.
        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertSessionHas('error');

        $swap->refresh();
        $this->assertSame('approved', $swap->status);
        $this->assertSame($theirsShift, $swap->requesterSchedule->fresh()->shift_id);
        $this->assertSame($mineShift, $swap->partnerSchedule->fresh()->shift_id);

        // Rejection after approval is equally impossible.
        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/reject", ['rejection_note' => 'Terlambat menolak.'])
            ->assertSessionHas('error');

        $this->assertSame('approved', $swap->fresh()->status);
    }

    // -------------------------------------------------- privileged accounts

    public function test_hr_cannot_change_role_of_or_deactivate_a_privileged_account(): void
    {
        $admin = $this->superAdminUser->employee ?? $this->makeEmployeeProfile($this->superAdminUser, 'ADM-001');

        $this->assertFalse($this->hrUser->can('update', $admin));
        $this->assertFalse($this->hrUser->can('delete', $admin));
        $this->assertFalse($this->hrUser->can('assignRole', $admin));
        $this->assertFalse($this->hrUser->can('manageAccount', $admin));

        $this->actingAsVerified($this->hrUser)
            ->put("/employees/{$admin->id}", $this->employeePayload($admin, ['role' => 'employee']))
            ->assertForbidden();

        $this->actingAsVerified($this->hrUser)
            ->delete("/employees/{$admin->id}")
            ->assertForbidden();

        $this->assertTrue($this->superAdminUser->fresh()->hasRole('super_admin'));
        $this->assertTrue($this->superAdminUser->fresh()->is_active);
    }

    public function test_role_assignment_authority_is_separate_from_employee_editing(): void
    {
        // Role assignment is gated on role.manage, which the employee-management
        // roles (hr_admin) and manager do not hold in this matrix.
        $this->assertTrue($this->hrUser->can('employee.manage'));
        $this->assertFalse($this->hrUser->can('role.manage'));
        $this->assertFalse($this->hrUser->can('assignRole', $this->teammate));

        $this->actingAsVerified($this->hrUser)
            ->put("/employees/{$this->teammate->id}", $this->employeePayload($this->teammate, ['role' => 'manager']))
            ->assertForbidden();

        $this->assertTrue($this->teammate->user->fresh()->hasRole('employee'));

        // Ordinary edits still work without touching the role.
        $payload = $this->employeePayload($this->teammate, ['name' => 'Rekan Tim Diperbarui']);
        unset($payload['role']);

        $this->actingAsVerified($this->hrUser)
            ->put("/employees/{$this->teammate->id}", $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Rekan Tim Diperbarui', $this->teammate->fresh()->name);
        $this->assertTrue($this->teammate->user->fresh()->hasRole('employee'));
    }

    public function test_hr_admin_holds_employee_management_but_not_role_or_account_control(): void
    {
        $this->assertTrue($this->hrUser->can('update', $this->teammate));
        $this->assertFalse($this->hrUser->can('assignRole', $this->teammate));
        $this->assertFalse($this->hrUser->can('manageAccount', $this->teammate));
    }

    public function test_privileged_target_detection_covers_administrative_permissions(): void
    {
        // An account granted payroll approval authority is privileged even when
        // its role label is not super_admin/hr_admin.
        $this->teammate->user->givePermissionTo('payroll.approve');
        $this->assertFalse($this->hrUser->can('update', $this->teammate->fresh()));
        $this->assertFalse((new EmployeePolicy)->delete($this->hrUser, $this->teammate->fresh()));

        // A target with no user account at all is not privileged.
        $detached = Employee::query()->create([
            'company_id' => $this->company->id,
            'employee_code' => 'NOACC-1',
            'name' => 'Tanpa Akun',
            'email' => 'noacc@hadir.test',
            'join_date' => '2024-01-01',
            'status' => 'active',
        ]);
        $this->assertFalse((new EmployeePolicy)->isPrivilegedTarget($detached));
        $this->assertTrue($this->hrUser->can('update', $detached));
    }

    public function test_super_admin_can_assign_roles_to_non_privileged_accounts(): void
    {
        $this->assertTrue($this->superAdminUser->can('assignRole', $this->teammate));

        $this->actingAsVerified($this->superAdminUser)
            ->put("/employees/{$this->teammate->id}", $this->employeePayload($this->teammate, ['role' => 'manager']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->teammate->user->fresh()->hasRole('manager'));
    }

    // ------------------------------------------------------------- bank data

    public function test_bank_account_is_visible_only_to_payroll_staff_or_the_owner(): void
    {
        $this->teammate->update(['bank_name' => 'Bank Uji', 'bank_account_number' => '1234567890']);

        // Manager sees the direct report but not the account number.
        $this->actingAsVerified($this->managerUser)
            ->get("/employees/{$this->teammate->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('employee.id', $this->teammate->id)
                ->where('employee.bank_name', null)
                ->where('employee.bank_account_number', null)
                ->where('canViewBank', false));

        // The owner sees their own account number.
        $this->actingAsVerified($this->teammate->user)
            ->get("/employees/{$this->teammate->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('employee.bank_account_number', '1234567890')
                ->where('canViewBank', true));

        // Payroll managers see it for everyone in the company.
        $this->actingAsVerified($this->superAdminUser)
            ->get("/employees/{$this->teammate->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('employee.bank_account_number', '1234567890')
                ->where('canViewBank', true));

        // Auditor reads payroll but must not receive the account number.
        $this->actingAsVerified($this->auditorUser)
            ->get("/employees/{$this->teammate->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('employee.bank_account_number', null)
                ->where('canViewBank', false));
    }

    public function test_employee_manager_cannot_overwrite_payroll_bank_fields(): void
    {
        $this->teammate->update(['bank_name' => 'Bank Lama', 'bank_account_number' => '999']);

        // payroll.view (auditor) reads payroll but is not allowed to move money.
        $this->assertFalse($this->auditorUser->can('managePayrollFields', Employee::class));

        $payload = $this->employeePayload($this->teammate);
        unset($payload['role'], $payload['user_active']);
        $payload['bank_name'] = 'Bank Pengganti';
        $payload['bank_account_number'] = '000';

        $this->actingAsVerified($this->auditorUser)
            ->put("/employees/{$this->teammate->id}", $payload)
            ->assertForbidden();

        $this->assertSame('Bank Lama', $this->teammate->fresh()->bank_name);
        $this->assertSame('999', $this->teammate->fresh()->bank_account_number);
    }

    public function test_role_without_payroll_manage_cannot_overwrite_bank_fields(): void
    {
        $this->teammate->update(['bank_name' => 'Bank Lama', 'bank_account_number' => '999']);

        // A record keeper that may edit employees but not payroll must not be
        // able to redirect a salary transfer.
        $recordKeeper = $this->makeCustomApprover('employee-clerk', [
            'employee.manage', 'employee.view.any', 'dashboard.view',
        ]);

        $this->assertTrue($recordKeeper->can('update', $this->teammate));
        $this->assertFalse($recordKeeper->can('managePayrollFields', Employee::class));

        $payload = $this->employeePayload($this->teammate);
        unset($payload['role'], $payload['user_active']);
        $payload['bank_name'] = 'Bank Pengganti';
        $payload['bank_account_number'] = '000';

        $this->actingAsVerified($recordKeeper)
            ->put("/employees/{$this->teammate->id}", $payload)
            ->assertRedirect();

        $this->assertSame('Bank Lama', $this->teammate->fresh()->bank_name);
        $this->assertSame('999', $this->teammate->fresh()->bank_account_number);
    }

    public function test_payroll_staff_can_update_bank_fields(): void
    {
        $payload = $this->employeePayload($this->teammate);
        unset($payload['role'], $payload['user_active']);
        $payload['bank_name'] = 'Bank Baru';
        $payload['bank_account_number'] = '555';

        $this->actingAsVerified($this->hrUser)
            ->put("/employees/{$this->teammate->id}", $payload)
            ->assertRedirect();

        $this->assertSame('Bank Baru', $this->teammate->fresh()->bank_name);
        $this->assertSame('555', $this->teammate->fresh()->bank_account_number);
    }

    // ---------------------------------------------------------------- audit

    public function test_audit_export_is_limited_to_audit_viewers(): void
    {
        AuditLog::record('audit.probe', null, [], ['note' => 'uji']);

        // Single-company decision: the trail is global, but permission-based.
        // HR holds permissions by blocklist, so audit access is explicitly denied;
        // super admin and auditor are the audit owners.
        $this->actingAsVerified($this->auditorUser)->get('/audit/export')->assertOk();
        $this->actingAsVerified($this->superAdminUser)->get('/audit/export')->assertOk();
        $this->actingAsVerified($this->hrUser)->get('/audit/export')->assertForbidden();

        $this->actingAsVerified($this->managerUser)->get('/audit/export')->assertForbidden();
        $this->actingAsVerified($this->employeeUser)->get('/audit/export')->assertForbidden();
    }

    // -------------------------------------------------------------- helpers

    private function makePayrollRun(Employee $employee, string $status, string $period = '2026-03'): PayrollRun
    {
        $run = PayrollRun::query()->create([
            'company_id' => $this->company->id,
            'period' => $period,
            'status' => $status,
            'created_by' => $this->hrUser->id,
            'revision' => 1,
        ]);

        PayrollItem::query()->create([
            'payroll_run_id' => $run->id,
            'employee_id' => $employee->id,
            'gross' => 5000000,
            'deductions' => 0,
            'net' => 5000000,
        ]);

        return $run;
    }

    private function makeShift(string $name): Shift
    {
        return Shift::query()->create([
            'company_id' => $this->company->id,
            'name' => $name,
            'start_time' => '16:00:00',
            'end_time' => '23:00:00',
            'crosses_midnight' => false,
            'break_minutes' => 60,
            'late_tolerance_minutes' => 10,
            'early_leave_tolerance_minutes' => 5,
            'overtime_tolerance_minutes' => 0,
            'color' => '#f97316',
            'is_active' => true,
        ]);
    }

    private function makePendingApprovalSwap(string $date): ShiftSwap
    {
        $otherShift = $this->makeShift('Sore');

        $mine = $this->makeSchedule($this->employee, $date, $this->shift, status: 'published');
        $theirs = $this->makeSchedule($this->teammate, $date, $otherShift, status: 'published');

        return ShiftSwap::query()->create([
            'requester_id' => $this->employee->id,
            'partner_id' => $this->teammate->id,
            'requester_schedule_id' => $mine->id,
            'partner_schedule_id' => $theirs->id,
            'reason' => 'Tukar shift karena keperluan keluarga.',
            'status' => 'pending_approval',
            'partner_accepted_at' => now('UTC'),
        ]);
    }

    private function foreignSchedule(string $date): Schedule
    {
        $company = Company::query()->create(['name' => 'PT Asing', 'timezone' => 'Asia/Makassar']);
        $employee = Employee::query()->create([
            'company_id' => $company->id,
            'employee_code' => 'EXT-'.str()->random(4),
            'name' => 'Karyawan Perusahaan Lain',
            'email' => str()->random(6).'@foreign.test',
            'join_date' => '2024-01-01',
            'status' => 'active',
        ]);

        $shift = Shift::query()->create([
            'company_id' => $company->id,
            'name' => 'Asing',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'crosses_midnight' => false,
            'is_active' => true,
        ]);

        return Schedule::query()->create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => $date,
            'status' => 'published',
        ]);
    }

    /**
     * Build an account whose authority comes from one purpose-built role, so a
     * test can hold exactly the permissions it wants to probe. A pre-existing
     * role would otherwise still contribute its permissions.
     *
     * @param  array<int, string>  $permissions
     */
    private function makeCustomApprover(string $roleName, array $permissions): User
    {
        $role = Role::findOrCreate($roleName, 'web');
        $role->syncPermissions($permissions);

        $user = $this->makeUser($roleName.'@hadir.test', $roleName, privileged: true);
        $user->syncRoles([$roleName]);

        return $user->fresh();
    }

    private function makeEmployeeProfile(User $user, string $code): Employee
    {
        return Employee::query()->create([
            'company_id' => $this->company->id,
            'user_id' => $user->id,
            'employee_code' => $code,
            'name' => $user->name,
            'email' => $user->email,
            'join_date' => '2024-01-01',
            'status' => 'active',
        ]);
    }

    /**
     * A complete, valid employee update payload.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function employeePayload(Employee $employee, array $overrides = []): array
    {
        return [
            'name' => $overrides['name'] ?? $employee->name,
            'email' => $employee->email,
            'employee_code' => $employee->employee_code,
            'phone' => $employee->phone,
            'join_date' => $employee->join_date->toDateString(),
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'work_location_id' => $employee->work_location_id,
            'manager_id' => $employee->manager_id,
            'role' => $overrides['role'] ?? ($employee->user?->primaryRole() ?? 'employee'),
            'status' => $employee->status,
            'user_active' => true,
            ...$overrides,
        ];
    }
}
