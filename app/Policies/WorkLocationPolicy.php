<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkLocation;

class WorkLocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('org.view');
    }

    public function view(User $user, WorkLocation $location): bool
    {
        return $user->can('org.view');
    }

    public function create(User $user): bool
    {
        return $user->can('org.manage');
    }

    public function update(User $user, WorkLocation $location): bool
    {
        return $user->can('org.manage');
    }

    public function delete(User $user, WorkLocation $location): bool
    {
        return $user->can('org.manage');
    }
}
