<?php

namespace Tests\Feature;

use App\Actions\Attendance\CalculateDailyAttendance;
use App\Enums\AttendanceStatus;
use App\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class AttendanceEngineTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    private const DATE = '2026-03-10';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    private function calculate(array $punches, array $options = [])
    {
        $schedule = array_key_exists('schedule', $options)
            ? $options['schedule']
            : $this->makeSchedule($this->employee, self::DATE);

        return app(CalculateDailyAttendance::class)->execute(
            schedule: $schedule,
            punches: $punches,
            workDate: self::DATE,
            isHoliday: $options['holiday'] ?? false,
            hasApprovedLeave: $options['leave'] ?? false,
            now: $this->companyAt(self::DATE, '20:00:00'),
            corrected: $options['corrected'] ?? false,
            approvedOvertimeMinutes: $options['approved_overtime'] ?? 0,
        );
    }

    private function punch(string $type, string $time, string $date = self::DATE): array
    {
        return ['type' => $type, 'time' => $this->companyAt($date, $time)];
    }

    public function test_on_time_shift_is_present_with_break_subtracted(): void
    {
        $result = $this->calculate([
            $this->punch('in', '07:58:00'),
            $this->punch('out', '17:02:00'),
        ]);

        $this->assertSame(AttendanceStatus::Present, $result->status);
        $this->assertSame(0, $result->lateMinutes);
        $this->assertSame(0, $result->earlyLeaveMinutes);
        $this->assertSame(60, $result->breakMinutes);
        $this->assertSame(484, $result->workedMinutes);
    }

    public function test_late_minutes_are_measured_after_tolerance(): void
    {
        $result = $this->calculate([
            $this->punch('in', '08:25:00'),
            $this->punch('out', '17:00:00'),
        ]);

        $this->assertSame(AttendanceStatus::Late, $result->status);
        $this->assertSame(15, $result->lateMinutes);
    }

    public function test_arrival_inside_tolerance_is_not_late(): void
    {
        $result = $this->calculate([
            $this->punch('in', '08:09:00'),
            $this->punch('out', '17:00:00'),
        ]);

        $this->assertSame(AttendanceStatus::Present, $result->status);
        $this->assertSame(0, $result->lateMinutes);
    }

    public function test_early_leave_uses_its_own_tolerance(): void
    {
        $result = $this->calculate([
            $this->punch('in', '08:00:00'),
            $this->punch('out', '16:40:00'),
        ]);

        $this->assertSame(15, $result->earlyLeaveMinutes);
    }

    public function test_approved_overtime_is_capped_by_actual_punch_out(): void
    {
        $result = $this->calculate(
            [$this->punch('in', '08:00:00'), $this->punch('out', '18:00:00')],
            ['approved_overtime' => 45],
        );

        $this->assertSame(45, $result->overtimeMinutes);
    }

    public function test_approval_cannot_create_minutes_that_were_not_worked(): void
    {
        $result = $this->calculate(
            [$this->punch('in', '08:00:00'), $this->punch('out', '17:30:00')],
            ['approved_overtime' => 60],
        );

        $this->assertSame(30, $result->overtimeMinutes);
    }

    public function test_overtime_below_thirty_minutes_is_not_counted(): void
    {
        $result = $this->calculate(
            [$this->punch('in', '08:00:00'), $this->punch('out', '17:20:00')],
            ['approved_overtime' => 30],
        );

        $this->assertSame(0, $result->overtimeMinutes);
    }

    public function test_overtime_without_approval_is_zero(): void
    {
        $result = $this->calculate([
            $this->punch('in', '08:00:00'),
            $this->punch('out', '19:00:00'),
        ]);

        $this->assertSame(0, $result->overtimeMinutes);
    }

    public function test_holiday_overtime_is_measured_from_all_worked_time(): void
    {
        $result = $this->calculate(
            [$this->punch('in', '09:00:00'), $this->punch('out', '12:00:00')],
            ['schedule' => null, 'holiday' => true, 'approved_overtime' => 120],
        );

        $this->assertSame(AttendanceStatus::Holiday, $result->status);
        $this->assertSame(120, $result->overtimeMinutes);
    }

    public function test_multiple_pairs_sum_worked_minutes_without_double_break(): void
    {
        $result = $this->calculate([
            $this->punch('in', '08:00:00'),
            $this->punch('out', '12:00:00'),
            $this->punch('in', '13:00:00'),
            $this->punch('out', '17:00:00'),
        ]);

        $this->assertSame(0, $result->breakMinutes);
        $this->assertSame(480, $result->workedMinutes);
        $this->assertCount(2, $result->pairs);
    }

    public function test_single_pair_of_exactly_six_hours_has_no_break(): void
    {
        $result = $this->calculate([
            $this->punch('in', '08:00:00'),
            $this->punch('out', '14:00:00'),
        ]);

        $this->assertSame(0, $result->breakMinutes);
        $this->assertSame(360, $result->workedMinutes);
    }

    public function test_single_pair_over_six_hours_subtracts_break_once(): void
    {
        $result = $this->calculate([
            $this->punch('in', '08:00:00'),
            $this->punch('out', '14:01:00'),
        ]);

        $this->assertSame(60, $result->breakMinutes);
        $this->assertSame(301, $result->workedMinutes);
    }

    public function test_open_pair_flags_missing_out_and_counts_no_worked_time(): void
    {
        $result = $this->calculate([$this->punch('in', '08:00:00')]);

        $this->assertSame(AttendanceStatus::Present, $result->status);
        $this->assertSame(0, $result->workedMinutes);
        $this->assertContains('missing_out', $result->flags);
    }

    public function test_scheduled_day_without_punches_is_absent(): void
    {
        $result = $this->calculate([]);

        $this->assertSame(AttendanceStatus::Absent, $result->status);
    }

    public function test_unscheduled_punch_is_off_schedule(): void
    {
        $result = $this->calculate(
            [$this->punch('in', '10:00:00')],
            ['schedule' => null],
        );

        $this->assertSame(AttendanceStatus::OffSchedule, $result->status);
    }

    public function test_unscheduled_day_without_punches_is_day_off(): void
    {
        $result = $this->calculate([], ['schedule' => null]);

        $this->assertSame(AttendanceStatus::DayOff, $result->status);
    }

    public function test_approved_leave_wins_over_presence(): void
    {
        $result = $this->calculate(
            [$this->punch('in', '08:00:00'), $this->punch('out', '17:00:00')],
            ['leave' => true],
        );

        $this->assertSame(AttendanceStatus::OnLeave, $result->status);
    }

    public function test_cross_midnight_shift_is_computed_on_its_start_date(): void
    {
        $night = Shift::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'crosses_midnight' => true,
            'break_minutes' => 60,
            'late_tolerance_minutes' => 10,
            'early_leave_tolerance_minutes' => 5,
            'overtime_tolerance_minutes' => 0,
            'color' => '#1e293b',
            'is_active' => true,
        ]);

        $result = $this->calculate(
            [
                $this->punch('in', '21:55:00'),
                $this->punch('out', '06:10:00', '2026-03-11'),
            ],
            ['schedule' => $this->makeSchedule($this->employee, self::DATE, $night)],
        );

        $this->assertSame(AttendanceStatus::Present, $result->status);
        $this->assertSame(0, $result->lateMinutes);
        $this->assertSame(0, $result->earlyLeaveMinutes);
        $this->assertSame(60, $result->breakMinutes);
        $this->assertSame(435, $result->workedMinutes);
        $this->assertSame(0, $result->overtimeMinutes);
    }

    public function test_late_and_overtime_can_coexist(): void
    {
        $result = $this->calculate(
            [$this->punch('in', '08:30:00'), $this->punch('out', '18:00:00')],
            ['approved_overtime' => 60],
        );

        $this->assertSame(AttendanceStatus::Late, $result->status);
        $this->assertSame(20, $result->lateMinutes);
        $this->assertSame(60, $result->overtimeMinutes);
    }
}
