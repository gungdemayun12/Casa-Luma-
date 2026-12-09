<?php

namespace App\Policies;

use App\Enums\RequestStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Access\DataScope;

class LeaveRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('leave.view');
    }

    public function view(User $user, LeaveRequest $leave): bool
    {
        return $user->can('leave.view') && DataScope::canSeeEmployee($user, $leave->employee);
    }

    public function create(User $user): bool
    {
        return $user->can('leave.request');
    }

    public function approve(User $user, LeaveRequest $leave): bool
    {
        if (
            $leave->status !== RequestStatus::Pending
            || ! $user->can('leave.approve')
            || $leave->employee_id === $user->employee?->id
        ) {
            return false;
        }

        return DataScope::canSeeEmployee($user, $leave->employee);
    }

    public function reject(User $user, LeaveRequest $leave): bool
    {
        return $this->approve($user, $leave);
    }
}
