<?php

namespace App\Support\Access;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DataScope
{
    public static function employeeIds(User $user): array
    {
        // Existing callers interpret [] as unrestricted, so an empty scope must
        // retain a non-matching ID rather than accidentally exposing all rows.
        return static::employees($user)->pluck('id')->all() ?: [0];
    }

    public static function employees(User $user): Builder
    {
        $query = Employee::query()->where('company_id', $user->company_id);

        if (! $user->company_id) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->can('employee.view.any')) {
            return $query;
        }

        $employee = $user->employee;
        if (! static::sameCompany($user, $employee)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->can('employee.view.team')) {
            return $query->where(fn (Builder $q) => $q->where('manager_id', $employee->id)->orWhere('id', $employee->id));
        }

        return $query->whereKey($employee->id);
    }

    public static function apply(Builder $query, User $user, string $column = 'employee_id'): Builder
    {
        return $query->whereIn($column, static::employees($user)->select('id'));
    }

    public static function sameCompany(User $user, ?Employee $employee): bool
    {
        return $user->company_id !== null && $employee !== null
            && (int) $user->company_id === (int) $employee->company_id;
    }

    public static function canSeeEmployee(User $user, ?Employee $employee): bool
    {
        if (! static::sameCompany($user, $employee)) {
            return false;
        }

        if ($user->can('employee.view.any')) {
            return true;
        }

        if (! static::sameCompany($user, $user->employee)) {
            return false;
        }

        if ($user->can('employee.view.team')) {
            return $employee->id === $user->employee->id || $employee->manager_id === $user->employee->id;
        }

        return $employee->id === $user->employee->id;
    }

    public static function canSeeSelfOnly(User $user): bool
    {
        return ! $user->can('employee.view.any')
            && ! $user->can('employee.view.team');
    }
}
