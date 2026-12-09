<?php

namespace App\Actions\Scheduling;

use App\Models\Schedule;
use App\Support\Time\CompanyTime;

class DetectScheduleConflicts
{
    /**
     * @return array<int, array{type: string, severity: string, message: string}>
     */
    public function execute(int $employeeId, string $workDate, ?int $ignoreScheduleId = null): array
    {
        $conflicts = [];
        $shift = Schedule::query()
            ->with('shift')
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', $workDate)
            ->when($ignoreScheduleId, fn ($q) => $q->where('id', '!=', $ignoreScheduleId))
            ->first();

        if ($shift) {
            $conflicts[] = [
                'type' => 'double_shift',
                'severity' => 'blocking',
                'message' => 'Karyawan sudah memiliki shift lain pada tanggal ini.',
            ];
        }

        $previous = Schedule::query()
            ->with('shift')
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', '<', $workDate)
            ->orderByDesc('work_date')
            ->first();

        $next = Schedule::query()
            ->with('shift')
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', '>', $workDate)
            ->orderBy('work_date')
            ->first();

        $target = Schedule::query()
            ->with('shift')
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', $workDate)
            ->when($ignoreScheduleId, fn ($q) => $q->where('id', '!=', $ignoreScheduleId))
            ->first();

        $currentStart = $target?->shift?->startAt($workDate);
        $currentEnd = $target?->shift?->endAt($workDate);

        if ($previous) {
            $prevDate = $previous->work_date->toDateString();
            $prevEnd = $previous->shift->endAt($prevDate);
            $start = ($currentStart ?? CompanyTime::at($workDate, '08:00:00'));
            $rest = $prevEnd->diffInMinutes($start, false);
            if ($rest < 480) {
                $conflicts[] = [
                    'type' => 'minimum_rest',
                    'severity' => 'warning',
                    'message' => 'Istirahat antar shift kurang dari 8 jam ('.$rest.' menit).',
                ];
            }
        }

        if ($next && $target) {
            $nextDate = $next->work_date->toDateString();
            $nextStart = $next->shift->startAt($nextDate);
            $end = $target->shift->endAt($workDate);
            $rest = $end->diffInMinutes($nextStart, false);
            if ($rest < 480) {
                $conflicts[] = [
                    'type' => 'minimum_rest',
                    'severity' => 'warning',
                    'message' => 'Shift berikutnya dimulai kurang dari 8 jam setelah shift ini selesai.',
                ];
            }
        }

        return $conflicts;
    }

    public function hasBlocking(array $conflicts): bool
    {
        foreach ($conflicts as $conflict) {
            if (($conflict['severity'] ?? '') === 'blocking') {
                return true;
            }
        }

        return false;
    }
}
