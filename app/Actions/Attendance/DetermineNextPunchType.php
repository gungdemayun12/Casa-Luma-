<?php

namespace App\Actions\Attendance;

use App\Enums\PunchType;
use App\Models\AttendancePunch;

class DetermineNextPunchType
{
    public function execute(int $employeeId, string $workDate): ?string
    {
        $types = AttendancePunch::query()
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', $workDate)
            ->where('status', 'accepted')
            ->orderBy('punched_at')
            ->orderBy('id')
            ->limit(2)
            ->pluck('type');

        if ($types->isEmpty()) {
            return 'in';
        }

        $firstType = $types->first();
        if ($firstType instanceof PunchType) {
            $firstType = $firstType->value;
        }

        if ($types->count() === 1 && $firstType === 'in') {
            return 'out';
        }

        return null;
    }
}
