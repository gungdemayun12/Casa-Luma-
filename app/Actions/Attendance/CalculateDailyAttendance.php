<?php

namespace App\Actions\Attendance;

use App\Actions\Attendance\Data\DailyAttendanceResult;
use App\Enums\AttendanceStatus;
use App\Models\Schedule;
use App\Models\Setting;
use App\Models\Shift;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;

class CalculateDailyAttendance
{
    /**
     * Calculate one work day using PRD 7.3 and 7.4.
     *
     * @param  array<int, array{type: string, time: CarbonImmutable|string}>  $punches
     */
    public function execute(
        ?Schedule $schedule,
        array $punches,
        string $workDate,
        bool $isHoliday = false,
        bool $hasApprovedLeave = false,
        ?CarbonImmutable $now = null,
        bool $corrected = false,
        int $approvedOvertimeMinutes = 0,
    ): DailyAttendanceResult {
        $now ??= CompanyTime::now();
        $normalized = $this->normalizePunches($punches);
        $sorted = $normalized;

        $shift = $schedule?->shift;
        $settings = [
            'late' => (int) Setting::get('default_late_tolerance_minutes', 10),
            'early' => (int) Setting::get('default_early_leave_tolerance_minutes', 5),
            'overtime' => (int) Setting::get('default_overtime_tolerance_minutes', 0),
            'absent' => (int) Setting::get('absent_after_minutes', 120),
        ];

        $lateTolerance = $shift?->late_tolerance_minutes ?? $settings['late'];
        $earlyTolerance = $shift?->early_leave_tolerance_minutes ?? $settings['early'];
        $overtimeTolerance = $shift?->overtime_tolerance_minutes ?? $settings['overtime'];
        $breakMinutes = $shift?->break_minutes ?? 0;

        $firstIn = null;
        $lastOut = null;
        foreach ($sorted as $punch) {
            if ($punch['type'] === 'in' && $firstIn === null) {
                $firstIn = $punch['time'];
            }
            if ($punch['type'] === 'out') {
                $lastOut = $punch['time'];
            }
        }

        $pairs = $this->pairPunches($sorted);
        $workedSeconds = 0;
        foreach ($pairs as $pair) {
            if ($pair['out'] !== null) {
                $workedSeconds += max(0, $pair['in']->diffInSeconds($pair['out'], false));
            }
        }

        $appliedBreak = 0;
        if ($workedSeconds > 0) {
            $workedMinutesRaw = (int) floor($workedSeconds / 60);
            $singleOpenPair = count($pairs) === 1 && $pairs[0]['out'] === null;

            // PRD 7.3: only a single uninterrupted pair longer than six hours
            // has the configured break subtracted. With multiple pairs the
            // gaps between them already represent unpaid time, so subtracting
            // the break again would undercount worked minutes.
            if (count($pairs) === 1 && ! $singleOpenPair && $workedMinutesRaw > 360) {
                $appliedBreak = $breakMinutes;
            }

            $workedSeconds = max(0, $workedSeconds - $appliedBreak * 60);
        }

        $workedMinutes = (int) floor($workedSeconds / 60);

        $lateMinutes = 0;
        $earlyLeaveMinutes = 0;
        $rawOvertimeMinutes = 0;

        if ($shift && $schedule) {
            $start = $shift->startAt($workDate);
            $end = $shift->endAt($workDate);

            if ($firstIn) {
                $lateMinutes = max(0, (int) floor($start->addMinutes($lateTolerance)->diffInMinutes($firstIn, false)));
            }

            if ($lastOut) {
                $earlyLeaveMinutes = max(0, (int) floor($lastOut->diffInMinutes($end->subMinutes($earlyTolerance), false)));
                $rawOvertimeMinutes = max(0, (int) floor($end->addMinutes($overtimeTolerance)->diffInMinutes($lastOut, false)));
            }
        }

        // PRD 7.11: overtime only counts when approved and must reach the
        // minimum. The payable amount is the overlap between what was approved
        // and what the punches actually prove; approval alone cannot create
        // minutes that were never worked. On holidays and rest days there is no
        // shift end, so all worked minutes form the overtime capacity.
        $minimumOvertimeMinutes = (int) Setting::get('minimum_overtime_minutes', 30);
        $overtimeCapacity = ($shift === null || $isHoliday)
            ? $workedMinutes
            : $rawOvertimeMinutes;

        $overtimeMinutes = 0;
        if ($approvedOvertimeMinutes > 0) {
            $overtimeMinutes = min($approvedOvertimeMinutes, max(0, $overtimeCapacity));
            if ($overtimeMinutes < $minimumOvertimeMinutes) {
                $overtimeMinutes = 0;
            }
        }

        // PRD 7.3: early punch before the window is rejected, not overtime. The
        // punch endpoint enforces the window; here we ensure negative values never leak.
        $lateMinutes = max(0, $lateMinutes);
        $earlyLeaveMinutes = max(0, $earlyLeaveMinutes);
        $rawOvertimeMinutes = max(0, $rawOvertimeMinutes);

        $flags = [];
        if (array_any($pairs, fn (array $pair) => $pair['out'] === null)) {
            $flags[] = 'missing_out';
        }
        if ($corrected) {
            $flags[] = 'corrected';
        }

        $status = $this->status(
            $schedule,
            $firstIn,
            $lateMinutes,
            $isHoliday,
            $hasApprovedLeave,
            $now,
            $workDate,
            $settings['absent'],
            $sorted !== [],
        );

        return new DailyAttendanceResult(
            status: $status,
            firstIn: $firstIn,
            lastOut: $lastOut,
            lateMinutes: $lateMinutes,
            earlyLeaveMinutes: $earlyLeaveMinutes,
            workedMinutes: $workedMinutes,
            overtimeMinutes: $overtimeMinutes,
            breakMinutes: $appliedBreak,
            flags: $flags,
            pairs: array_map(fn (array $pair) => [
                'in' => $pair['in']->toIso8601String(),
                'out' => $pair['out']?->toIso8601String(),
                'minutes' => $pair['out'] ? max(0, (int) $pair['in']->diffInMinutes($pair['out'], false)) : 0,
            ], $pairs),
        );
    }

    private function status(
        ?Schedule $schedule,
        ?CarbonImmutable $firstIn,
        int $lateMinutes,
        bool $isHoliday,
        bool $hasApprovedLeave,
        CarbonImmutable $now,
        string $workDate,
        int $absentAfterMinutes,
        bool $hasPunches,
    ): AttendanceStatus {
        if ($isHoliday) {
            return AttendanceStatus::Holiday;
        }

        if (! $schedule) {
            return $hasPunches ? AttendanceStatus::OffSchedule : AttendanceStatus::DayOff;
        }

        if ($hasApprovedLeave) {
            return AttendanceStatus::OnLeave;
        }

        if ($firstIn === null) {
            // Absence rows are only materialized after the cutoff by the
            // attendance:mark-absent command; a day without punches stays
            // absent here for recalculation of past periods.
            return AttendanceStatus::Absent;
        }

        return $lateMinutes > 0 ? AttendanceStatus::Late : AttendanceStatus::Present;
    }

    /**
     * @param  array<int, array{type: string, time: CarbonImmutable}>  $punches
     * @return array<int, array{in: CarbonImmutable, out: ?CarbonImmutable}>
     */
    private function pairPunches(array $punches): array
    {
        $pairs = [];
        $open = null;

        foreach ($punches as $punch) {
            if ($punch['type'] === 'in') {
                if ($open === null) {
                    $open = $punch['time'];
                }
            } elseif ($open !== null) {
                $pairs[] = ['in' => $open, 'out' => $punch['time']];
                $open = null;
            }
        }

        if ($open !== null) {
            $pairs[] = ['in' => $open, 'out' => null];
        }

        return $pairs;
    }

    /**
     * @param  array<int, array{type: string, time: CarbonImmutable|string}>  $punches
     * @return array<int, array{type: string, time: CarbonImmutable}>
     */
    private function normalizePunches(array $punches): array
    {
        $normalized = [];
        foreach ($punches as $punch) {
            $time = $punch['time'] instanceof CarbonImmutable
                ? $punch['time']
                : CarbonImmutable::parse($punch['time']);

            $normalized[] = [
                'type' => $punch['type'],
                'time' => $time->setTimezone(CompanyTime::timezone()),
            ];
        }

        usort($normalized, fn (array $a, array $b) => $a['time']->timestamp <=> $b['time']->timestamp);

        return $normalized;
    }
}
