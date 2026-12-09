<?php

namespace Tests\Feature\Payroll;

use App\Actions\Attendance\CalculateDailyAttendance;
use App\Actions\Payroll\CalculatePayroll;
use App\Models\AttendanceDay;
use App\Models\EmployeeSalary;
use App\Models\OvertimeRequest;
use App\Models\PayrollSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class PayrollCalculationRegressionTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public static function overtimeCases(): array
    {
        return [
            'zero actual' => [0, 'workday', 0, 0],
            'actual less than approved' => [60, 'workday', 60, 30000],
            'below minimum' => [20, 'workday', 0, 0],
            'holiday rate' => [60, 'holiday', 60, 40000],
            'rest day rate despite off schedule status' => [60, 'day_off', 60, 40000],
        ];
    }

    #[DataProvider('overtimeCases')]
    public function test_payroll_pays_frozen_actual_overtime_at_the_approved_day_type_rate(int $actual, string $type, int $payable, int $amount): void
    {
        $date = '2026-03-02';
        $schedule = $type === 'workday' ? $this->makeSchedule($this->employee, $date) : null;
        $start = $type === 'workday' ? '08:00:00' : '17:00:00';
        $result = app(CalculateDailyAttendance::class)->execute(
            schedule: $schedule,
            punches: [
                ['type' => 'in', 'time' => $this->companyAt($date, $start)],
                ['type' => 'out', 'time' => $this->companyAt($date, '17:00:00')->addMinutes($actual)],
            ],
            workDate: $date,
            isHoliday: $type === 'holiday',
            approvedOvertimeMinutes: 120,
        );
        $this->assertSame($payable, $result->overtimeMinutes);

        AttendanceDay::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => $date,
            'status' => $result->status,
            'overtime_minutes' => $result->overtimeMinutes,
        ]);
        OvertimeRequest::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => $date,
            'planned_minutes' => 120,
            'approved_minutes' => 120,
            'day_type' => $type,
            'reason' => 'Payroll regression',
            'status' => 'approved',
        ]);
        // An approval on another date must not manufacture payable attendance.
        OvertimeRequest::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => '2026-03-03',
            'planned_minutes' => 120,
            'approved_minutes' => 120,
            'day_type' => 'holiday',
            'reason' => 'No attendance',
            'status' => 'approved',
        ]);

        $salary = new EmployeeSalary(['base_salary' => 3520000, 'fixed_allowance' => 440000]);
        $settings = new PayrollSetting(['rounding' => 1]);
        $calculator = app(CalculatePayroll::class);
        $calculation = $calculator->execute($this->employee, '2026-03', $salary, $settings);

        $this->assertSame(22, $calculation->workingDays);
        $this->assertSame($amount, $calculation->overtimePay);
        $this->assertSame(3960000 + $amount, $calculation->gross);
        $this->assertSame(3960000 + $amount, $calculation->net);
        $this->assertSame($payable, $calculation->snapshot['overtime_minutes'][$type]);
        $lines = collect($calculation->lines)->where('category', 'overtime');
        $this->assertSame($amount, (int) $lines->sum('amount'));
        $this->assertCount($amount > 0 ? 1 : 0, $lines);

        AttendanceDay::query()->where('employee_id', $this->employee->id)->update(['overtime_minutes' => 120]);
        $replayed = $calculator->execute($this->employee, '2026-03', $salary, $settings, $calculation->snapshot);
        $this->assertSame($amount, $replayed->overtimePay);
        $this->assertSame($calculation->net, $replayed->net);
    }

    public function test_month_end_joiner_with_positive_salary_and_no_entitled_workdays_receives_zero(): void
    {
        $this->employee->update(['join_date' => '2026-05-31']);
        $calculation = app(CalculatePayroll::class)->execute(
            $this->employee,
            '2026-05',
            new EmployeeSalary(['base_salary' => 3360000, 'fixed_allowance' => 420000]),
            new PayrollSetting(['rounding' => 1, 'attendance_allowance' => 210000]),
        );

        $this->assertSame(21, $calculation->workingDays);
        $this->assertSame(0, $calculation->entitledDays);
        $this->assertSame(0, $calculation->baseProrated);
        $this->assertSame(0, $calculation->fixedAllowance);
        $this->assertSame(0, $calculation->attendanceAllowance);
        $this->assertSame(0, $calculation->gross);
        $this->assertSame(0, $calculation->net);
        $line = collect($calculation->lines)->firstWhere('category', 'fixed_allowance');
        $this->assertSame(0, $line['quantity']);
        $this->assertSame(20000, $line['rate']);
        $this->assertSame(0, $line['amount']);
    }

    public function test_fixed_allowance_daily_rate_matches_proration_even_without_base_salary(): void
    {
        $this->employee->update(['join_date' => '2026-03-16']);
        $calculation = app(CalculatePayroll::class)->execute(
            $this->employee,
            '2026-03',
            new EmployeeSalary(['base_salary' => 0, 'fixed_allowance' => 440000]),
            new PayrollSetting(['rounding' => 1]),
        );

        $line = collect($calculation->lines)->firstWhere('category', 'fixed_allowance');
        $this->assertSame(12, $line['quantity']);
        $this->assertSame(20000, $line['rate']);
        $this->assertSame(240000, $line['amount']);
        $this->assertSame($line['quantity'] * $line['rate'], $line['amount']);
        $this->assertSame(240000, $calculation->net);
    }
}
