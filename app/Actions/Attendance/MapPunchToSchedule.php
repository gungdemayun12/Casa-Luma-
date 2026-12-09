<?php

namespace App\Actions\Attendance;

use App\Models\Schedule;
use App\Models\Setting;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;

class MapPunchToSchedule
{
    /**
     * Find the schedule a punch belongs to using PRD 7.2:
     * window = shift_start - 120 minutes .. shift_end + 240 minutes.
     * If two schedules match, choose the one with the closest start time.
     */
    public function execute(int $employeeId, CarbonImmutable $punchedAt): ?Schedule
    {
        $companyPunch = $punchedAt->setTimezone(CompanyTime::timezone());
        $before = (int) Setting::get('punch_window_before_minutes', 120);
        $after = (int) Setting::get('punch_window_after_minutes', 240);

        $candidates = Schedule::query()
            ->with('shift')
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', '>=', $companyPunch->copy()->subDays(2)->toDateString())
            ->whereDate('work_date', '<=', $companyPunch->copy()->addDays(2)->toDateString())
            ->get();

        $best = null;
        $bestDelta = null;

        foreach ($candidates as $schedule) {
            $workDate = $schedule->work_date->toDateString();
            $start = $schedule->shift->startAt($workDate);
            $end = $schedule->shift->endAt($workDate);
            $windowStart = $start->subMinutes($before);
            $windowEnd = $end->addMinutes($after);

            if ($companyPunch->betweenIncluded($windowStart, $windowEnd)) {
                $delta = abs($start->diffInSeconds($companyPunch, false));
                if ($bestDelta === null || $delta < $bestDelta) {
                    $best = $schedule;
                    $bestDelta = $delta;
                }
            }
        }

        return $best;
    }
}
