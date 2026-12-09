<?php

namespace App\Policies;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\User;
use App\Support\Access\DataScope;

class AttendanceDayPolicy
{
    public function viewAny(User $user): bool
    {
        // Only review registers exist; self-service users use "Absensi saya".
        return $user->can('attendance.view.any') || $user->can('attendance.view.team');
    }

    public function view(User $user, AttendanceDay $day): bool
    {
        if (! DataScope::sameCompany($user, $day->employee)) {
            return false;
        }

        if ($user->can('attendance.view.any')) {
            return true;
        }

        if ($user->can('attendance.view.team') && $user->employee) {
            return $day->employee_id === $user->employee->id
                || $day->employee?->manager_id === $user->employee->id;
        }

        return $day->employee_id === $user->employee?->id;
    }

    public function viewEmployeeDate(User $user, int $employeeId): bool
    {
        if (! DataScope::sameCompany($user, Employee::find($employeeId))) {
            return false;
        }

        if ($user->can('attendance.view.any')) {
            return true;
        }

        if ($user->can('attendance.view.team') && $user->employee) {
            return $employeeId === $user->employee->id
                || Employee::query()->whereKey($employeeId)->where('manager_id', $user->employee->id)->exists();
        }

        return $employeeId === $user->employee?->id;
    }

    public function review(User $user, AttendanceDay $day): bool
    {
        // Segregation of duties: nobody may verify or flag their own day.
        if ($user->employee?->id === $day->employee_id) {
            return false;
        }

        return $user->can('attendance.review') && DataScope::canSeeEmployee($user, $day->employee);
    }

    public function viewSelfie(User $user, AttendanceDay $day): bool
    {
        if (! $user->can('selfie.view')) {
            return false;
        }

        return DataScope::canSeeEmployee($user, $day->employee);
    }
}
