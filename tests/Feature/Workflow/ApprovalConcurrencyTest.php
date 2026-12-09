<?php

namespace Tests\Feature\Workflow;

use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PeriodLock;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Support\Time\CompanyTime;
use App\Support\Workflow\StatusTransition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * Stage 3 part A: approval concurrency.
 *
 * Approve/reject/cancel used to check the status before the transaction and then
 * write it back unconditionally, so two reviewers could both win and the stored
 * status could disagree with the attendance effects. Every decision now reloads
 * the row under a lock inside a transaction and only commits from "pending".
 */
class ApprovalConcurrencyTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public function test_leave_approve_then_reject_keeps_the_first_decision(): void
    {
        $leave = $this->makeLeave('2026-05-11');

        $this->actingAsVerified($this->managerUser)
            ->post("/leave/{$leave->id}/approve", ['note' => 'Disetujui'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(RequestStatus::Approved, $leave->fresh()->status);

        // A second reviewer acting on a stale page must not flip the decision.
        // The policy already refuses a decided request, so the endpoint answers
        // 403 instead of writing a contradicting status.
        $this->actingAsVerified($this->hrUser)
            ->post("/leave/{$leave->id}/reject", ['rejection_note' => 'Terlambat menolak.'])
            ->assertForbidden();

        $fresh = $leave->fresh();
        $this->assertSame(RequestStatus::Approved, $fresh->status);
        $this->assertNull($fresh->rejection_note);
        $this->assertSame($this->managerUser->id, $fresh->approved_by);
    }

    public function test_leave_reject_then_approve_keeps_the_rejection(): void
    {
        $leave = $this->makeLeave('2026-05-12');

        $this->actingAsVerified($this->managerUser)
            ->post("/leave/{$leave->id}/reject", ['rejection_note' => 'Beban kerja sedang tinggi.'])
            ->assertSessionHas('success');

        $this->actingAsVerified($this->hrUser)
            ->post("/leave/{$leave->id}/approve", ['note' => 'Disetujui belakangan.'])
            ->assertForbidden();

        $fresh = $leave->fresh();
        $this->assertSame(RequestStatus::Rejected, $fresh->status);
        $this->assertSame('Beban kerja sedang tinggi.', $fresh->rejection_note);
    }

    public function test_overtime_approval_is_applied_only_once(): void
    {
        $overtime = $this->makeOvertime('2026-05-13', 120);

        $this->actingAsVerified($this->managerUser)
            ->post("/overtime/{$overtime->id}/approve", ['approved_minutes' => 90])
            ->assertSessionHas('success');

        $first = $overtime->fresh();
        $this->assertSame(RequestStatus::Approved, $first->status);
        $this->assertSame(90, $first->approved_minutes);

        // A competing approval with a different amount must not overwrite.
        $this->actingAsVerified($this->hrUser)
            ->post("/overtime/{$overtime->id}/approve", ['approved_minutes' => 30])
            ->assertForbidden();

        $this->assertSame(90, $overtime->fresh()->approved_minutes);

        $this->actingAsVerified($this->hrUser)
            ->post("/overtime/{$overtime->id}/reject", ['rejection_note' => 'Dibatalkan setelah disetujui.'])
            ->assertForbidden();

        $this->assertSame(RequestStatus::Approved, $overtime->fresh()->status);
    }

    public function test_correction_approval_records_adjustments_exactly_once(): void
    {
        $date = '2026-05-14';
        $day = AttendanceDay::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => $date,
            'status' => 'present',
            'trust_level' => 'verified',
        ]);

        $correction = $this->makeCorrection($date);

        $this->actingAsVerified($this->managerUser)
            ->post("/corrections/{$correction->id}/approve", ['note' => 'Koreksi disetujui'])
            ->assertSessionHas('success');

        $this->assertSame(CorrectionStatus::Approved, $correction->fresh()->status);
        $adjustments = $day->fresh()->adjustments()->where('correction_id', $correction->id)->count();
        $this->assertSame(1, $adjustments);

        // A competing rejection must not add a second decision.
        $this->actingAsVerified($this->hrUser)
            ->post("/corrections/{$correction->id}/reject", ['rejection_note' => 'Terlambat menolak.'])
            ->assertForbidden();

        $this->assertSame(CorrectionStatus::Approved, $correction->fresh()->status);
        $this->assertSame(1, $day->fresh()->adjustments()->where('correction_id', $correction->id)->count());
    }

    public function test_cancelling_an_already_approved_leave_is_refused(): void
    {
        $leave = $this->makeLeave('2026-05-15');

        $this->actingAsVerified($this->managerUser)
            ->post("/leave/{$leave->id}/approve")
            ->assertSessionHas('success');

        // The request no longer belongs to the employee, so the cancel route
        // refuses before touching the approved record.
        $this->actingAsVerified($this->employeeUser)
            ->post("/leave/{$leave->id}/cancel")
            ->assertForbidden();

        $this->assertSame(RequestStatus::Approved, $leave->fresh()->status);
    }

    public function test_cancelling_a_pending_leave_still_works_for_the_owner(): void
    {
        $leave = LeaveRequest::query()->create([
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->leaveTypeId(),
            'start_date' => '2026-05-18',
            'end_date' => '2026-05-18',
            'reason' => 'Keperluan keluarga yang tidak dapat ditunda.',
            'status' => RequestStatus::Pending->value,
        ]);

        $this->actingAsVerified($this->employeeUser)
            ->post("/leave/{$leave->id}/cancel")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(RequestStatus::Cancelled, $leave->fresh()->status);
    }

    public function test_status_transition_reports_a_lost_race_instead_of_overwriting(): void
    {
        $overtime = $this->makeOvertime('2026-05-16', 60);

        $first = StatusTransition::run($overtime, ['pending'], 'approved', ['approved_minutes' => 45], function () {
            // side effect marker
        });

        $this->assertNotNull($first);
        $this->assertSame(45, $overtime->fresh()->approved_minutes);

        $effects = 0;
        $second = StatusTransition::run($overtime->fresh(), ['pending'], 'rejected', [], function () use (&$effects) {
            $effects++;
        });

        $this->assertNull($second, 'A transition from a stale status must not apply.');
        $this->assertSame(0, $effects, 'No side effect may run for a lost transition.');
        $this->assertSame(RequestStatus::Approved, $overtime->fresh()->status);
    }

    public function test_shift_swap_accept_cannot_be_repeated_or_hijacked(): void
    {
        $this->travelTo(CompanyTime::at('2026-03-10', '09:00:00'));

        $date = '2026-04-02';
        $mine = $this->makeSchedule($this->employee, $date, $this->shift, status: 'published');
        $theirs = $this->makeSchedule($this->teammate, $date, $this->soreShift(), status: 'published');

        $swap = ShiftSwap::query()->create([
            'requester_id' => $this->employee->id,
            'partner_id' => $this->teammate->id,
            'requester_schedule_id' => $mine->id,
            'partner_schedule_id' => $theirs->id,
            'reason' => 'Tukar shift karena keperluan keluarga.',
            'status' => 'pending_partner',
        ]);

        // Only the named partner may accept.
        $this->actingAsVerified($this->employeeUser)
            ->post("/shift-swaps/{$swap->id}/accept")
            ->assertForbidden();

        $this->actingAsVerified($this->teammate->user)
            ->post("/shift-swaps/{$swap->id}/accept")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('pending_approval', $swap->fresh()->status);

        // A duplicate accept from a stale screen must not re-run the transition.
        $this->actingAsVerified($this->teammate->user)
            ->post("/shift-swaps/{$swap->id}/accept")
            ->assertForbidden();

        $this->assertSame('pending_approval', $swap->fresh()->status);
    }

    public function test_status_transition_blocks_the_two_step_interleaving(): void
    {
        $leave = LeaveRequest::query()->create([
            'employee_id' => $this->teammate->id,
            'leave_type_id' => LeaveType::query()->firstOrCreate(
                ['company_id' => $this->company->id, 'name' => 'Cuti Tahunan'],
                ['is_paid' => true, 'is_active' => true],
            )->id,
            'start_date' => '2026-04-05',
            'end_date' => '2026-04-05',
            'reason' => 'Keperluan keluarga yang tidak dapat ditunda.',
            'status' => RequestStatus::Pending->value,
        ]);

        // Reviewer A validates against the pending row, then reviewer B commits
        // first. Reviewer A's stale model must not be able to write afterwards.
        $staleCopy = LeaveRequest::query()->findOrFail($leave->id);

        StatusTransition::run($leave, ['pending'], 'rejected', ['rejection_note' => 'Ditolak lebih dulu.'], function () {
            // no side effects needed
        });

        $applied = StatusTransition::run($staleCopy, ['pending'], 'approved', [], function () {
            // must never run
        });

        $this->assertNull($applied);
        $this->assertSame(RequestStatus::Rejected, $leave->fresh()->status);
        $this->assertSame('Ditolak lebih dulu.', $leave->fresh()->rejection_note);
    }

    public function test_locked_periods_still_block_decisions(): void
    {
        $overtime = $this->makeOvertime('2026-05-17', 60);

        PeriodLock::query()->create([
            'company_id' => $this->company->id,
            'period' => '2026-05',
            'status' => 'locked',
            'locked_by' => $this->hrUser->id,
            'locked_at' => now('UTC'),
        ]);

        $this->actingAsVerified($this->managerUser)
            ->post("/overtime/{$overtime->id}/approve", ['approved_minutes' => 60])
            ->assertSessionHas('error');

        $this->assertSame(RequestStatus::Pending, $overtime->fresh()->status);
    }

    // -------------------------------------------------------------- helpers

    private function makeLeave(string $date): LeaveRequest
    {
        return LeaveRequest::query()->create([
            'employee_id' => $this->teammate->id,
            'leave_type_id' => $this->leaveTypeId(),
            'start_date' => $date,
            'end_date' => $date,
            'reason' => 'Keperluan keluarga yang tidak dapat ditunda.',
            'status' => RequestStatus::Pending->value,
        ]);
    }

    private function leaveTypeId(): int
    {
        return LeaveType::query()->firstOrCreate(
            ['company_id' => $this->company->id, 'name' => 'Cuti Tahunan'],
            ['is_paid' => true, 'is_active' => true],
        )->id;
    }

    private function soreShift(): Shift
    {
        return Shift::query()->firstOrCreate(
            ['company_id' => $this->company->id, 'name' => 'Sore'],
            [
                'start_time' => '16:00:00',
                'end_time' => '23:00:00',
                'crosses_midnight' => false,
                'break_minutes' => 60,
                'late_tolerance_minutes' => 10,
                'early_leave_tolerance_minutes' => 5,
                'overtime_tolerance_minutes' => 0,
                'color' => '#f97316',
                'is_active' => true,
            ],
        );
    }

    private function makeOvertime(string $date, int $plannedMinutes): OvertimeRequest
    {
        return OvertimeRequest::query()->create([
            'employee_id' => $this->teammate->id,
            'work_date' => $date,
            'planned_minutes' => $plannedMinutes,
            'day_type' => 'workday',
            'reason' => 'Menyelesaikan pekerjaan mendesak.',
            'status' => RequestStatus::Pending->value,
        ]);
    }

    private function makeCorrection(string $date): AttendanceCorrection
    {
        return AttendanceCorrection::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => $date,
            'type' => CorrectionType::MissingIn->value,
            'requested_in_at' => CompanyTime::at($date, '08:00:00')->setTimezone('UTC'),
            'reason' => 'Lupa absen masuk karena urusan mendesak.',
            'status' => CorrectionStatus::Pending->value,
        ]);
    }
}
