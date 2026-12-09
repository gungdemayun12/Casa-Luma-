<?php

namespace App\Policies;

use App\Models\Schedule;
use App\Models\User;
use App\Support\Access\DataScope;

class SchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('schedule.view');
    }

    public function view(User $user, Schedule $schedule): bool
    {
        return DataScope::canSeeEmployee($user, $schedule->employee);
    }

    public function create(User $user): bool
    {
        return $user->can('schedule.manage');
    }

    public function update(User $user, Schedule $schedule): bool
    {
        return $user->can('schedule.manage')
            && $this->withinScope($user, $schedule);
    }

    public function delete(User $user, Schedule $schedule): bool
    {
        return $this->update($user, $schedule);
    }

    public function publish(User $user): bool
    {
        return $user->can('schedule.publish');
    }

    /**
     * Update and delete share one scope rule so the two paths cannot drift.
     *
     * Fail closed: the schedule must carry an employee, the employee must belong
     * to the actor's company, and the actor must be able to see that employee
     * (company reader or the employee's own manager). An account without an
     * employee profile can no longer fall through to "allowed".
     */
    private function withinScope(User $user, Schedule $schedule): bool
    {
        $employee = $schedule->employee;

        if ($employee === null || ! DataScope::sameCompany($user, $employee)) {
            return false;
        }

        if ($user->can('employee.view.any')) {
            return true;
        }

        $self = $user->employee;

        if (! DataScope::sameCompany($user, $self)) {
            return false;
        }

        if ($user->can('employee.view.team')) {
            return (int) $employee->id === (int) $self->id
                || (int) $employee->manager_id === (int) $self->id;
        }

        return (int) $employee->id === (int) $self->id;
    }
}
