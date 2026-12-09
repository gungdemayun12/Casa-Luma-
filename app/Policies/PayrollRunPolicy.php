<?php

namespace App\Policies;

use App\Models\PayrollRun;
use App\Models\User;

class PayrollRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payroll.view');
    }

    public function view(User $user, PayrollRun $run): bool
    {
        return $user->can('payroll.view') && (int) $run->company_id === (int) $user->company_id;
    }

    public function create(User $user): bool
    {
        return $user->can('payroll.manage');
    }

    public function update(User $user, PayrollRun $run): bool
    {
        return $user->can('payroll.manage') && (int) $run->company_id === (int) $user->company_id && $run->isEditable();
    }

    public function approve(User $user, PayrollRun $run): bool
    {
        return $user->can('payroll.approve') && (int) $run->company_id === (int) $user->company_id && $run->created_by !== $user->id;
    }

    public function export(User $user): bool
    {
        return $user->can('payroll.export');
    }

    /**
     * Payroll staff holding payroll.view may preview drafts and pending runs as
     * part of their preparation duty. Anyone else may only read their OWN
     * payslip, and only once the run has been released (approved). Draft and
     * pending amounts are not final and must not leak to employees.
     */
    public function payslip(User $user, PayrollRun $run, int $employeeId): bool
    {
        if ((int) $run->company_id !== (int) $user->company_id) {
            return false;
        }

        $own = $user->employee !== null && (int) $user->employee->id === $employeeId;

        if ($own && $user->can('payslip.view.self')) {
            return $run->status === 'approved';
        }

        if (! $user->can('payroll.view')) {
            return false;
        }

        return $run->status === 'approved' || $user->can('payroll.manage');
    }
}
