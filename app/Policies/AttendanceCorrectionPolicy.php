<?php

namespace App\Policies;

use App\Enums\CorrectionStatus;
use App\Models\AttendanceCorrection;
use App\Models\User;
use App\Support\Access\DataScope;

class AttendanceCorrectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('correction.view');
    }

    public function view(User $user, AttendanceCorrection $correction): bool
    {
        return $user->can('correction.view') && DataScope::canSeeEmployee($user, $correction->employee);
    }

    public function create(User $user): bool
    {
        return $user->can('correction.request');
    }

    public function approve(User $user, AttendanceCorrection $correction): bool
    {
        if ($correction->status !== CorrectionStatus::Pending || ! $user->can('correction.approve')) {
            return false;
        }

        if ($correction->employee_id === $user->employee?->id) {
            return false;
        }

        return DataScope::canSeeEmployee($user, $correction->employee);
    }

    public function reject(User $user, AttendanceCorrection $correction): bool
    {
        return $this->approve($user, $correction);
    }
}
