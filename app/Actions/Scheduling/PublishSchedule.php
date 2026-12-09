<?php

namespace App\Actions\Scheduling;

use App\Models\AuditLog;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishSchedule
{
    public function __construct(private readonly DetectScheduleConflicts $conflicts)
    {
    }

    public function execute(string $fromDate, string $toDate, User $actor, ?int $departmentId = null): int
    {
        if (\App\Models\PeriodLock::lockedMonthInRange($fromDate, $toDate) !== null) {
            throw ValidationException::withMessages(['period' => 'Periode jadwal ini sudah dikunci.']);
        }

        $schedules = Schedule::query()
            ->with(['employee', 'shift'])
            ->visibleEmployee($actor)
            ->whereDate('work_date', '>=', $fromDate)
            ->whereDate('work_date', '<=', $toDate)
            ->where('status', 'draft')
            ->when($departmentId, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $departmentId)))
            ->get();

        foreach ($schedules as $schedule) {
            $found = $this->conflicts->execute(
                $schedule->employee_id,
                $schedule->work_date->toDateString(),
                $schedule->id,
            );

            if ($this->conflicts->hasBlocking($found)) {
                throw ValidationException::withMessages([
                    'period' => 'Jadwal '.$schedule->employee->name.' pada '.$schedule->work_date->toDateString().' memiliki konflik yang harus diperbaiki.',
                ]);
            }
        }

        return DB::transaction(function () use ($schedules, $actor) {
            foreach ($schedules as $schedule) {
                $schedule->update([
                    'status' => 'published',
                    'published_at' => now('UTC'),
                    'published_by' => $actor->id,
                ]);
            }

            AuditLog::record('schedule.published', null, [], [
                'count' => $schedules->count(),
                'from' => $schedules->min('work_date')?->toDateString(),
                'to' => $schedules->max('work_date')?->toDateString(),
            ], $actor);

            return $schedules->count();
        });
    }

    public function unpublish(Schedule $schedule, User $actor): void
    {
        if (\App\Models\PeriodLock::isDateLocked($schedule->work_date->toDateString())) {
            throw ValidationException::withMessages(['period' => 'Periode jadwal ini sudah dikunci.']);
        }

        $schedule->update(['status' => 'draft', 'published_at' => null, 'published_by' => null]);
        AuditLog::record('schedule.unpublished', $schedule, ['status' => 'published'], ['status' => 'draft'], $actor);
    }
}
