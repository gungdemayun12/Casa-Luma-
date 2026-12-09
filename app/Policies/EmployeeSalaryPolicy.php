<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

class EmployeeSalaryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payroll.view') || $user->can('payroll.manage');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $user->can('payroll.view') || $user->can('payroll.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('payroll.manage');
    }
}
