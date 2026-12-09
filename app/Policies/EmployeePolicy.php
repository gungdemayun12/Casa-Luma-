<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use App\Support\Access\DataScope;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('employee.view.any') || $user->can('employee.view.team') || $user->can('employee.view.self');
    }

    public function view(User $user, Employee $employee): bool
    {
        // Object-level reads still require a matching directory permission, so a
        // role that lost list access cannot keep reading records via direct URL.
        $mayRead = $user->can('employee.view.any') || $user->can('employee.view.team') || $user->can('employee.view.self');

        return $mayRead && DataScope::canSeeEmployee($user, $employee);
    }

    public function create(User $user): bool
    {
        return $user->can('employee.manage');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->can('employee.manage')
            && DataScope::sameCompany($user, $employee)
            && ! $this->isPrivilegedTarget($employee);
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $this->update($user, $employee);
    }

    public function invite(User $user, Employee $employee): bool
    {
        return $this->update($user, $employee);
    }

    public function viewSalary(User $user, Employee $employee): bool
    {
        return DataScope::sameCompany($user, $employee)
            && ($user->can('payroll.view') || $user->can('payroll.manage'));
    }

    /**
     * Bank account details are payroll data, not directory data. Only payroll
     * managers or the account owner may read them; a manager looking at a direct
     * report must not receive the full account number, and merely reading
     * payroll (auditor) does not authorise moving money.
     */
    public function viewBankAccount(User $user, Employee $employee): bool
    {
        if (! DataScope::sameCompany($user, $employee)) {
            return false;
        }

        if ($user->can('payroll.manage')) {
            return true;
        }

        return (int) $employee->id === (int) $user->employee?->id;
    }

    /**
     * Assigning an account role is a separate authority from editing employee
     * data, and it never covers a privileged account (an HR admin must not be
     * able to promote or demote an administrator).
     */
    public function assignRole(User $user, Employee $employee): bool
    {
        return $user->can('role.manage')
            && $user->can('employee.manage')
            && DataScope::sameCompany($user, $employee)
            && ! $this->isPrivilegedTarget($employee);
    }

    /**
     * Changing whether an account may sign in is account administration, not
     * employee record keeping, so it needs role.manage as well.
     */
    public function manageAccount(User $user, Employee $employee): bool
    {
        return $user->can('role.manage')
            && DataScope::sameCompany($user, $employee)
            && ! $this->isPrivilegedTarget($employee);
    }

    /**
     * Payroll and schedule data is written by payroll staff; a plain employee
     * record manager must not be able to overwrite it through the employee form.
     */
    public function managePayrollFields(User $user): bool
    {
        return $user->can('payroll.manage');
    }

    /**
     * A target account is privileged when it holds an administrative role or
     * carries the sensitive permissions those roles stand for.
     */
    public function isPrivilegedTarget(Employee $employee): bool
    {
        $target = $employee->user;

        if ($target === null) {
            return false;
        }

        if ($target->hasAnyRole(['super_admin', 'hr_admin'])) {
            return true;
        }

        return $target->can('payroll.approve')
            || $target->can('payroll.manage')
            || $target->can('period.unlock')
            || $target->can('role.manage')
            || $target->can('settings.manage');
    }
}
