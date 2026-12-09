<?php

namespace App\Actions\Attendance;

use App\Enums\CorrectionStatus;
use App\Enums\RequestStatus;
use App\Enums\TrustLevel;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PeriodLock;
use App\Models\Schedule;
use App\Models\Setting;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class RecalculateAttendanceDay
{
    public function __construct(private readonly CalculateDailyAttendance $calculator) {}

    public function execute(Employee $employee, string $workDate, bool $allowFuture = false): ?AttendanceDay
    {
        // A locked period is frozen for payroll. No punch, correction, leave,
        // overtime, swap or scheduled recalculation may rewrite it.
        if (PeriodLock::isDateLocked($workDate)) {
            throw ValidationException::withMessages([
                'period' => 'Periode absensi ini sudah dikunci dan tidak dapat dihitung ulang.',
            ]);
        }

        $companyId = $employee->company_id;
        $date = CarbonImmutable::parse($workDate, CompanyTime::timezone())->startOfDay();
        $today = CompanyTime::today();

        $schedule = Schedule::query()
            ->with('shift')
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate)
            ->first();

        $holiday = Holiday::query()
            ->where('company_id', $companyId)
            ->whereDate('date', $workDate)
            ->exists();

        $leave = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Approved->value)
            ->whereDate('start_date', '<=', $workDate)
            ->whereDate('end_date', '>=', $workDate)
            ->exists();

        $overtime = OvertimeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Approved->value)
            ->whereDate('work_date', $workDate)
            ->first();

        $punches = AttendancePunch::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'accepted')
            ->where(function ($query) use ($workDate) {
                $query->whereDate('work_date', $workDate)
                    ->orWhereHas('attendanceDay', fn ($q) => $q->whereDate('work_date', $workDate));
            })
            ->orderBy('punched_at')
            ->get();

        $corrections = AttendanceCorrection::query()
            ->where('employee_id', $employee->id)
            ->where('status', CorrectionStatus::Approved->value)
            ->whereDate('work_date', $workDate)
            ->get();

        $hasActivity = $punches->isNotEmpty() || $corrections->isNotEmpty();

        if (! $hasActivity && ! $leave && ! $holiday && ! $schedule) {
            return null;
        }

        if (! $hasActivity && $schedule && $date->greaterThanOrEqualTo($today) && ! $allowFuture) {
            $cutoff = $schedule->shift->startAt($workDate)->addMinutes((int) Setting::get('absent_after_minutes', 120));
            if (CompanyTime::now()->lessThan($cutoff)) {
                return null;
            }
        }

        $normalized = $punches->map(fn (AttendancePunch $punch) => [
            'type' => $punch->type->value,
            'time' => CarbonImmutable::parse($punch->getRawOriginal('punched_at'), 'UTC')->setTimezone(CompanyTime::timezone()),
        ])->all();

        $corrected = false;
        $requestedIn = null;
        $requestedOut = null;

        foreach ($corrections as $correction) {
            $corrected = true;
            if ($correction->requested_in_at) {
                $requestedIn = CarbonImmutable::parse($correction->getRawOriginal('requested_in_at'), 'UTC')->setTimezone(CompanyTime::timezone());
            }
            if ($correction->requested_out_at) {
                $requestedOut = CarbonImmutable::parse($correction->getRawOriginal('requested_out_at'), 'UTC')->setTimezone(CompanyTime::timezone());
            }
        }

        if ($corrected) {
            if ($requestedIn) {
                $normalized = array_values(array_filter($normalized, fn (array $p) => $p['type'] !== 'in'));
                $normalized[] = ['type' => 'in', 'time' => $requestedIn];
            }
            if ($requestedOut) {
                $normalized = array_values(array_filter($normalized, fn (array $p) => $p['type'] !== 'out'));
                $normalized[] = ['type' => 'out', 'time' => $requestedOut];
            }
        }

        $result = $this->calculator->execute(
            schedule: $schedule,
            punches: $normalized,
            workDate: $workDate,
            isHoliday: $holiday,
            hasApprovedLeave: $leave,
            now: CompanyTime::now(),
            corrected: $corrected,
            approvedOvertimeMinutes: $overtime?->approved_minutes ?? 0,
        );

        $punchFlags = $punches->flatMap(fn (AttendancePunch $punch) => $punch->risk_flags ?? [])->all();
        $flags = array_values(array_unique(array_merge($result->flags, $punchFlags)));

        $trust = TrustLevel::fromFlags($flags);

        $day = AttendanceDay::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate)
            ->firstOrNew();
        $day->fill([
            'employee_id' => $employee->id,
            'work_date' => $workDate,
            'schedule_id' => $schedule?->id,
            'status' => $result->status,
            'first_in_at' => $result->firstIn?->setTimezone('UTC'),
            'last_out_at' => $result->lastOut?->setTimezone('UTC'),
            'late_minutes' => $result->lateMinutes,
            'early_leave_minutes' => $result->earlyLeaveMinutes,
            'worked_minutes' => $result->workedMinutes,
            'overtime_minutes' => $result->overtimeMinutes,
            'break_minutes' => $result->breakMinutes,
            'trust_level' => $trust,
            'flags' => $flags,
            'calculated_at' => now('UTC'),
        ])->save();

        AttendancePunch::query()
            ->where('employee_id', $employee->id)
            ->where(function ($query) use ($workDate) {
                $query->whereDate('work_date', $workDate)
                    ->orWhereNull('work_date');
            })
            ->where('status', 'accepted')
            ->whereBetween('punched_at', [
                CompanyTime::at($workDate, '00:00:00')->subHours(6)->setTimezone('UTC'),
                CompanyTime::at($workDate, '00:00:00')->addHours(30)->setTimezone('UTC'),
            ])
            ->update(['attendance_day_id' => $day->id, 'schedule_id' => $schedule?->id, 'work_date' => $workDate]);

        return $day;
    }
}
