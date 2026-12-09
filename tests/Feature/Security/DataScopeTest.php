<?php

namespace Tests\Feature\Security;

use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\ShiftSwap;
use App\Support\Time\CompanyTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * Proves that data scope is enforced in HTTP handlers, not just hidden in the
 * React navigation. Each "outsider" employee is managed by a different manager.
 */
class DataScopeTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public function test_manager_can_view_direct_report(): void
    {
        $this->actingAsVerified($this->managerUser)
            ->get("/employees/{$this->teammate->id}")
            ->assertOk();
    }

    public function test_manager_cannot_view_employee_from_another_team(): void
    {
        $this->actingAsVerified($this->managerUser)
            ->get("/employees/{$this->outsider->id}")
            ->assertForbidden();
    }

    public function test_employee_cannot_view_colleague_record(): void
    {
        $this->actingAsVerified($this->employeeUser)
            ->get("/employees/{$this->teammate->id}")
            ->assertForbidden();
    }

    public function test_employee_can_view_own_record(): void
    {
        $this->actingAsVerified($this->employeeUser)
            ->get("/employees/{$this->employee->id}")
            ->assertOk();
    }

    public function test_auditor_can_read_any_employee_but_cannot_mutate(): void
    {
        $this->actingAsVerified($this->auditorUser)
            ->get("/employees/{$this->outsider->id}")
            ->assertOk();

        $this->actingAsVerified($this->auditorUser)
            ->delete("/employees/{$this->outsider->id}")
            ->assertForbidden();
    }

    public function test_attendance_show_respects_team_scope(): void
    {
        $own = $this->makeAttendanceDay($this->teammate, '2026-03-02');
        $foreign = $this->makeAttendanceDay($this->outsider, '2026-03-02');

        $this->actingAsVerified($this->managerUser)
            ->get("/attendance/{$own->id}")
            ->assertOk();

        $this->actingAsVerified($this->managerUser)
            ->get("/attendance/{$foreign->id}")
            ->assertForbidden();

        $this->actingAsVerified($this->managerUser)
            ->post("/attendance/{$foreign->id}/review", ['note' => 'ok'])
            ->assertForbidden();
    }

    public function test_employee_cannot_read_teammate_attendance_detail(): void
    {
        $foreign = $this->makeAttendanceDay($this->teammate, '2026-03-02');

        $this->actingAsVerified($this->employeeUser)
            ->get("/attendance/{$foreign->id}")
            ->assertForbidden();
    }

    public function test_manager_can_approve_team_correction_but_not_outsider(): void
    {
        $team = $this->makeCorrection($this->teammate, '2026-03-02');
        $foreign = $this->makeCorrection($this->outsider, '2026-03-02');

        $this->actingAsVerified($this->managerUser)
            ->post("/corrections/{$team->id}/approve")
            ->assertRedirect();

        $this->assertSame(CorrectionStatus::Approved, $team->fresh()->status);

        $this->actingAsVerified($this->managerUser)
            ->post("/corrections/{$foreign->id}/approve")
            ->assertForbidden();

        $this->assertSame(CorrectionStatus::Pending, $foreign->fresh()->status);
    }

    public function test_manager_cannot_approve_own_correction(): void
    {
        $own = $this->makeCorrection($this->manager, '2026-03-02');

        $this->actingAsVerified($this->managerUser)
            ->post("/corrections/{$own->id}/approve")
            ->assertForbidden();

        $this->assertSame(CorrectionStatus::Pending, $own->fresh()->status);
    }

    public function test_leave_scope_and_self_approval_are_enforced(): void
    {
        $type = LeaveType::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Cuti Tahunan',
            'is_paid' => true,
            'is_active' => true,
        ]);

        $today = CompanyTime::today()->toDateString();
        $team = $this->makeLeave($this->teammate, $type, $today);
        $foreign = $this->makeLeave($this->outsider, $type, $today);
        $own = $this->makeLeave($this->manager, $type, CompanyTime::today()->subDay()->toDateString());

        $this->actingAsVerified($this->managerUser)
            ->get('/leave?status=pending')
            ->assertInertia(fn ($page) => $page
                ->where('requests.data.0.id', $team->id)
                ->where('requests.data.0.can_approve', true)
                ->where('requests.data.1.can_approve', false));

        $this->actingAsVerified($this->managerUser)
            ->post("/leave/{$team->id}/approve")
            ->assertRedirect();
        $this->assertSame(RequestStatus::Approved, $team->fresh()->status);

        $this->actingAsVerified($this->managerUser)
            ->post("/leave/{$foreign->id}/approve")
            ->assertForbidden();
        $this->assertSame(RequestStatus::Pending, $foreign->fresh()->status);

        $this->actingAsVerified($this->managerUser)
            ->post("/leave/{$own->id}/approve")
            ->assertForbidden();
        $this->assertSame(RequestStatus::Pending, $own->fresh()->status);
    }

    public function test_super_admin_can_see_and_approve_another_employees_leave(): void
    {
        $type = LeaveType::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Cuti Tahunan',
            'is_paid' => true,
            'is_active' => true,
        ]);
        $leave = $this->makeLeave($this->outsider, $type, CompanyTime::today()->toDateString());

        $this->assertTrue($this->superAdminUser->can('leave.approve'));
        $this->assertTrue($this->superAdminUser->can('employee.view.any'));
        $this->assertTrue($this->superAdminUser->can('approve', $leave));

        $this->actingAsVerified($this->superAdminUser)
            ->get('/leave?status=pending')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('requests.data.0.id', $leave->id)
                ->where('requests.data.0.can_approve', true));

        $this->actingAsVerified($this->superAdminUser)
            ->post("/leave/{$leave->id}/approve")
            ->assertRedirect();

        $this->assertSame(RequestStatus::Approved, $leave->fresh()->status);

        $this->actingAsVerified($this->superAdminUser)
            ->get('/leave?status=approved')
            ->assertInertia(fn ($page) => $page->where('requests.data.0.can_approve', false));
    }

    public function test_manager_sees_actions_only_for_pending_team_corrections_and_overtime(): void
    {
        $date = CompanyTime::today()->toDateString();
        $correction = $this->makeCorrection($this->teammate, $date);
        $overtime = $this->makeOvertime($this->teammate, $date);

        $this->actingAsVerified($this->managerUser)
            ->get("/corrections?status=pending&from={$date}&to={$date}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('corrections.data.0.id', $correction->id)
                ->where('corrections.data.0.can_approve', true));

        $this->actingAsVerified($this->managerUser)
            ->get("/overtime?status=pending&from={$date}&to={$date}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('requests.data.0.id', $overtime->id)
                ->where('requests.data.0.can_approve', true));

        $this->actingAsVerified($this->managerUser)
            ->post("/corrections/{$correction->id}/approve")
            ->assertRedirect();
        $this->actingAsVerified($this->managerUser)
            ->post("/overtime/{$overtime->id}/approve", ['approved_minutes' => 60])
            ->assertRedirect();

        $this->actingAsVerified($this->managerUser)
            ->get("/corrections?status=approved&from={$date}&to={$date}")
            ->assertInertia(fn ($page) => $page->where('corrections.data.0.can_approve', false));
        $this->actingAsVerified($this->managerUser)
            ->get("/overtime?status=approved&from={$date}&to={$date}")
            ->assertInertia(fn ($page) => $page->where('requests.data.0.can_approve', false));
    }

    public function test_manager_sees_shift_swap_scope_but_needs_publication_authority_to_approve(): void
    {
        $date = CompanyTime::today()->addDay()->toDateString();
        $requesterSchedule = $this->makeSchedule($this->teammate, $date);
        $partnerSchedule = $this->makeSchedule($this->employee, $date);
        $swap = ShiftSwap::query()->create([
            'requester_id' => $this->teammate->id,
            'partner_id' => $this->employee->id,
            'requester_schedule_id' => $requesterSchedule->id,
            'partner_schedule_id' => $partnerSchedule->id,
            'reason' => 'Tukar jadwal untuk keperluan keluarga.',
            'status' => 'pending_approval',
            'partner_accepted_at' => now('UTC'),
        ]);

        // The default manager role holds shift_swap.approve inside its team but
        // not schedule.publish: approving would republish two schedules, so the
        // decision authority stays with HR/super admin.
        $this->actingAsVerified($this->managerUser)
            ->get('/shift-swaps?status=pending_approval')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('swaps.data.0.id', $swap->id)
                ->where('swaps.data.0.can_approve', false));

        $this->actingAsVerified($this->managerUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertForbidden();

        $this->assertSame('pending_approval', $swap->fresh()->status);

        $this->actingAsVerified($this->superAdminUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertRedirect();

        $this->assertSame('approved', $swap->fresh()->status);
    }

    public function test_overtime_scope_and_self_approval_are_enforced(): void
    {
        $team = $this->makeOvertime($this->teammate, '2026-03-05');
        $foreign = $this->makeOvertime($this->outsider, '2026-03-05');
        $own = $this->makeOvertime($this->manager, '2026-03-05');

        $this->actingAsVerified($this->managerUser)
            ->post("/overtime/{$team->id}/approve", ['approved_minutes' => 60])
            ->assertRedirect();
        $this->assertSame(RequestStatus::Approved, $team->fresh()->status);

        $this->actingAsVerified($this->managerUser)
            ->post("/overtime/{$foreign->id}/approve", ['approved_minutes' => 60])
            ->assertForbidden();
        $this->assertSame(RequestStatus::Pending, $foreign->fresh()->status);

        $this->actingAsVerified($this->managerUser)
            ->post("/overtime/{$own->id}/approve", ['approved_minutes' => 60])
            ->assertForbidden();
    }

    public function test_employee_cannot_reach_management_screens(): void
    {
        $this->actingAsVerified($this->employeeUser)->get('/payroll')->assertForbidden();
        $this->actingAsVerified($this->employeeUser)->get('/audit')->assertForbidden();
        $this->actingAsVerified($this->employeeUser)->get('/settings/system')->assertForbidden();
        $this->actingAsVerified($this->employeeUser)->get('/reports/export')->assertForbidden();
    }

    private function makeAttendanceDay(Employee $employee, string $date): AttendanceDay
    {
        return AttendanceDay::query()->create([
            'employee_id' => $employee->id,
            'work_date' => $date,
            'status' => 'present',
            'trust_level' => 'verified',
        ]);
    }

    private function makeCorrection(Employee $employee, string $date): AttendanceCorrection
    {
        return AttendanceCorrection::query()->create([
            'employee_id' => $employee->id,
            'work_date' => $date,
            'type' => CorrectionType::MissingIn->value,
            'requested_in_at' => $this->companyAt($date, '08:00:00'),
            'reason' => 'Lupa absen masuk karena urusan mendesak.',
            'status' => CorrectionStatus::Pending->value,
        ]);
    }

    private function makeLeave(Employee $employee, LeaveType $type, string $date): LeaveRequest
    {
        return LeaveRequest::query()->create([
            'employee_id' => $employee->id,
            'leave_type_id' => $type->id,
            'start_date' => $date,
            'end_date' => $date,
            'reason' => 'Keperluan keluarga yang tidak dapat ditunda.',
            'status' => RequestStatus::Pending->value,
        ]);
    }

    private function makeOvertime(Employee $employee, string $date): OvertimeRequest
    {
        return OvertimeRequest::query()->create([
            'employee_id' => $employee->id,
            'work_date' => $date,
            'planned_minutes' => 90,
            'day_type' => 'workday',
            'reason' => 'Menyelesaikan laporan bulanan.',
            'status' => RequestStatus::Pending->value,
        ]);
    }
}
