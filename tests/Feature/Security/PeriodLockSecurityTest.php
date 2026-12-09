<?php

namespace Tests\Feature\Security;

use App\Actions\Attendance\ProcessPunch;
use App\Actions\Attendance\PunchInput;
use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Actions\Scheduling\PublishSchedule;
use App\Exceptions\PunchRejectedException;
use App\Models\AttendanceCorrection;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PeriodLock;
use App\Models\ShiftSwap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class PeriodLockSecurityTest extends TestCase
{
    use CreatesHadirWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
        $this->travelTo($this->companyAt('2026-03-10', '08:05:00'));
    }

    private function lockMarch(): void
    {
        PeriodLock::query()->create(['company_id' => $this->company->id, 'period' => '2026-03', 'status' => 'locked']);
    }

    public function test_locked_punch_is_audited_as_rejected_without_an_accepted_partial_write(): void
    {
        $this->makeSchedule($this->employee, '2026-03-10');
        $this->lockMarch();
        $input = new PunchInput($this->employee, 'in', now()->toIso8601String(), null, null, null, null, null, null, null, null, (string) Str::uuid());
        try {
            app(ProcessPunch::class)->execute($input);
            $this->fail('Locked punch was accepted.');
        } catch (PunchRejectedException $exception) {
            $this->assertSame('period_locked', $exception->errorCode);
        }
        $this->assertDatabaseMissing('attendance_punches', ['status' => 'accepted']);
        $this->assertDatabaseHas('attendance_punches', ['rejection_code' => 'period_locked', 'status' => 'rejected']);
        $this->assertDatabaseCount('attendance_days', 0);
    }

    public function test_overnight_punch_uses_locked_shift_start_month_not_current_month(): void
    {
        $this->shift->update(['start_time' => '23:00:00', 'end_time' => '07:00:00', 'crosses_midnight' => true]);
        $this->makeSchedule($this->employee, '2026-03-31');
        $this->lockMarch();
        $this->travelTo($this->companyAt('2026-03-31', '23:05:00'));
        $input = new PunchInput($this->employee, 'in', now()->toIso8601String(), null, null, null, null, null, null, null, null, (string) Str::uuid());
        try {
            app(ProcessPunch::class)->execute($input);
            $this->fail('Overnight locked punch accepted.');
        } catch (PunchRejectedException $exception) {
            $this->assertSame('period_locked', $exception->errorCode);
        }
        $this->assertDatabaseMissing('attendance_punches', ['status' => 'accepted']);
    }

    public function test_domain_recalculation_cannot_rewrite_a_locked_day(): void
    {
        $this->makeSchedule($this->employee, '2026-03-10');
        $day = app(RecalculateAttendanceDay::class)->execute($this->employee, '2026-03-10', true);
        $before = $day->fresh()->getAttributes();
        $this->lockMarch();
        try {
            app(RecalculateAttendanceDay::class)->execute($this->employee, '2026-03-10', true);
            $this->fail('Locked day recalculated.');
        } catch (ValidationException) {
            $this->assertSame($before, $day->fresh()->getAttributes());
        }
    }

    public function test_domain_publication_checks_interior_months_and_unpublication(): void
    {
        $schedule = $this->makeSchedule($this->employee, '2026-03-10');
        $this->lockMarch();
        foreach (['publish', 'unpublish'] as $operation) {
            try {
                $publisher = app(PublishSchedule::class);
                $operation === 'publish'
                    ? $publisher->execute('2026-02-28', '2026-04-01', $this->hrUser)
                    : $publisher->unpublish($schedule, $this->hrUser);
                $this->fail('Locked publication changed.');
            } catch (ValidationException) {
                $this->assertSame('published', $schedule->fresh()->status);
            }
        }
    }

    public function test_holidays_cannot_be_added_or_deleted_in_locked_month(): void
    {
        $holiday = Holiday::query()->create(['company_id' => $this->company->id, 'date' => '2026-03-11', 'name' => 'Libur']);
        $this->lockMarch();
        $this->actingAsVerified($this->hrUser)->post('/organization/holidays', ['date' => '2026-03-12', 'name' => 'Libur baru'])->assertSessionHasErrors('date');
        $this->delete('/organization/holidays/'.$holiday->id)->assertSessionHas('error');
        $this->assertDatabaseCount('holidays', 1);
    }

    public function test_swap_checks_both_schedule_dates_before_acceptance_and_approval(): void
    {
        $mine = $this->makeSchedule($this->employee, '2026-04-01');
        $theirs = $this->makeSchedule($this->teammate, '2026-03-31');
        $swap = ShiftSwap::query()->create([
            'requester_id' => $this->employee->id, 'partner_id' => $this->teammate->id,
            'requester_schedule_id' => $mine->id, 'partner_schedule_id' => $theirs->id,
            'reason' => 'Tukar jadwal kerja', 'status' => 'pending_partner',
        ]);
        $this->lockMarch();
        $this->actingAs($this->teammate->user)->post('/shift-swaps/'.$swap->id.'/accept')->assertSessionHas('error');
        $this->assertSame('pending_partner', $swap->fresh()->status);
        $swap->update(['status' => 'pending_approval']);
        $this->actingAsVerified($this->hrUser)->post('/shift-swaps/'.$swap->id.'/approve')->assertSessionHas('error');
        $this->assertSame('pending_approval', $swap->fresh()->status);
    }

    public function test_schedule_http_mutations_are_blocked_after_lock(): void
    {
        $schedule = $this->makeSchedule($this->employee, '2026-03-10');
        $this->lockMarch();
        $this->actingAsVerified($this->hrUser)->put('/schedules/'.$schedule->id, ['shift_id' => $this->shift->id])->assertSessionHas('error');
        $this->delete('/schedules/'.$schedule->id)->assertSessionHas('error');
        $this->post('/schedules/publish', ['from_date' => '2026-02-28', 'to_date' => '2026-04-01'])->assertSessionHasErrors('from_date');
        $this->assertSame('published', $schedule->fresh()->status);
    }

    public function test_cross_month_leave_submission_checks_end_month(): void
    {
        $type = LeaveType::query()->create(['company_id' => $this->company->id, 'name' => 'Tahunan', 'code' => 'annual', 'is_active' => true]);
        $this->lockMarch();
        $this->actingAs($this->employeeUser)->post('/leave', ['leave_type_id' => $type->id, 'start_date' => '2026-02-28', 'end_date' => '2026-03-02', 'reason' => 'Keperluan keluarga mendesak'])->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_pending_correction_leave_and_overtime_cannot_be_approved_after_lock(): void
    {
        $type = LeaveType::query()->create(['company_id' => $this->company->id, 'name' => 'Tahunan', 'code' => 'annual', 'is_active' => true]);
        $correction = AttendanceCorrection::query()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-03-10', 'type' => 'missing_in', 'reason' => 'Lupa absen masuk', 'status' => 'pending']);
        $leave = LeaveRequest::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $type->id, 'start_date' => '2026-02-28', 'end_date' => '2026-03-02', 'reason' => 'Cuti keluarga', 'status' => 'pending']);
        $overtime = OvertimeRequest::query()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-03-10', 'planned_minutes' => 60, 'reason' => 'Pekerjaan tambahan', 'status' => 'pending']);
        $this->lockMarch();
        foreach (['corrections' => $correction, 'leave' => $leave, 'overtime' => $overtime] as $path => $model) {
            $this->actingAsVerified($this->hrUser)->post('/'.$path.'/'.$model->id.'/approve', ['approved_minutes' => 60])->assertSessionHas('error');
            $this->assertSame('pending', $model->fresh()->status->value);
        }
        $this->assertDatabaseCount('attendance_days', 0);
    }
}
