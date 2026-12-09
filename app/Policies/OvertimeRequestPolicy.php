<?php

namespace App\Policies;

use App\Enums\RequestStatus;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Support\Access\DataScope;

class OvertimeRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('overtime.view');
    }

    public function view(User $user, OvertimeRequest $overtime): bool
    {
        return $user->can('overtime.view') && DataScope::canSeeEmployee($user, $overtime->employee);
    }

    public function create(User $user): bool
    {
        return $user->can('overtime.request');
    }

    public function approve(User $user, OvertimeRequest $overtime): bool
    {
        if (
            $overtime->status !== RequestStatus::Pending
            || ! $user->can('overtime.approve')
            || $overtime->employee_id === $user->employee?->id
        ) {
            return false;
        }

        return DataScope::canSeeEmployee($user, $overtime->employee);
    }

    public function reject(User $user, OvertimeRequest $overtime): bool
    {
        return $this->approve($user, $overtime);
    }
}
