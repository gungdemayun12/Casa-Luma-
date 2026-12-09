<?php

namespace App\Actions\Payroll;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollItemLine;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\PeriodLock;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GeneratePayrollRun
{
    public function __construct(private readonly CalculatePayroll $calculator)
    {
    }

    public function execute(string $period, User $actor, ?int $companyId = null): PayrollRun
    {
        if (! PeriodLock::isLocked($period)) {
            throw ValidationException::withMessages([
                'period' => 'Payroll hanya dapat dibuat dari periode absensi yang sudah dikunci.',
            ]);
        }

        $companyId ??= Company::current()?->id;
        $existing = PayrollRun::query()
            ->where('company_id', $companyId)
            ->where('period', $period)
            ->whereIn('status', ['draft', 'pending', 'approved'])
            ->first();

        if ($existing) {
            throw ValidationException::withMessages([
                'period' => 'Payroll untuk periode ini sudah ada (status: '.$existing->status.').',
            ]);
        }

        return DB::transaction(function () use ($period, $actor, $companyId) {
            $run = PayrollRun::query()->create([
                'company_id' => $companyId,
                'period' => $period,
                'status' => 'draft',
                'created_by' => $actor->id,
                'revision' => 1,
            ]);

            $this->fillItems($run);

            AuditLog::record('payroll.created', $run, [], [
                'period' => $period,
                'status' => 'draft',
                'total_net' => $run->fresh()->total_net,
            ], $actor);

            return $run->fresh(['items.employee']);
        });
    }

    public function recalculate(PayrollRun $run, User $actor): PayrollRun
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['run' => 'Hanya payroll berstatus draf yang dapat dihitung ulang.']);
        }

        DB::transaction(function () use ($run, $actor) {
            $run->items()->delete();
            $this->fillItems($run);
            AuditLog::record('payroll.recalculated', $run, [], ['period' => $run->period], $actor);
        });

        return $run->fresh(['items.employee']);
    }

    public function submit(PayrollRun $run, User $actor): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['run' => 'Hanya payroll draf yang dapat diajukan.']);
        }

        $run->update(['status' => 'pending']);
        AuditLog::record('payroll.submitted', $run, ['status' => 'draft'], ['status' => 'pending'], $actor);
    }

    public function approve(PayrollRun $run, User $actor): void
    {
        if (! in_array($run->status, ['draft', 'pending'], true)) {
            throw ValidationException::withMessages(['run' => 'Payroll ini tidak dapat disetujui pada status saat ini.']);
        }

        if ($run->created_by === $actor->id) {
            throw ValidationException::withMessages(['run' => 'Pembuat payroll tidak dapat menyetujui run yang sama.']);
        }

        $run->update([
            'status' => 'approved',
            'approved_by' => $actor->id,
            'approved_at' => now('UTC'),
        ]);

        AuditLog::record('payroll.approved', $run, ['status' => $run->getOriginal('status')], [
            'status' => 'approved',
            'total_net' => $run->total_net,
        ], $actor);
    }

    public function cancelApproval(PayrollRun $run, User $actor, string $reason): PayrollRun
    {
        if ($run->status !== 'approved') {
            throw ValidationException::withMessages(['run' => 'Hanya payroll disetujui yang dapat dibatalkan.']);
        }

        return DB::transaction(function () use ($run, $actor, $reason) {
            $run->update(['status' => 'cancelled', 'cancel_reason' => $reason]);

            $revision = PayrollRun::query()->create([
                'company_id' => $run->company_id,
                'period' => $run->period,
                'status' => 'draft',
                'created_by' => $actor->id,
                'revision' => $run->revision + 1,
                'parent_id' => $run->id,
            ]);

            $this->fillItems($revision);

            AuditLog::record('payroll.revision_created', $revision, ['parent' => $run->id, 'reason' => $reason], [
                'revision' => $revision->revision,
                'period' => $revision->period,
            ], $actor);

            return $revision->fresh(['items.employee']);
        });
    }

    private function fillItems(PayrollRun $run): void
    {
        $period = $run->period;
        $start = $period.'-01';
        $end = date('Y-m-t', strtotime($start));
        $settings = PayrollSetting::current();

        $employees = Employee::query()
            ->where('company_id', $run->company_id)
            ->where('status', 'active')
            ->whereDate('join_date', '<=', $end)
            ->with(['department', 'position'])
            ->orderBy('name')
            ->get();

        $totals = ['gross' => 0, 'deductions' => 0, 'net' => 0];

        foreach ($employees as $employee) {
            $salary = $employee->currentSalary($end);
            $calc = $this->calculator->execute($employee, $period, $salary, $settings);

            $item = PayrollItem::query()->create([
                'payroll_run_id' => $run->id,
                'employee_id' => $employee->id,
                'attendance_snapshot' => $calc->snapshot,
                'salary_snapshot' => [
                    'base_salary' => $salary?->base_salary ?? 0,
                    'fixed_allowance' => $salary?->fixed_allowance ?? 0,
                    'effective_from' => $salary?->effective_from?->toDateString(),
                    'employee_code' => $employee->employee_code,
                    'name' => $employee->name,
                    'department' => $employee->department?->name,
                    'position' => $employee->position?->name,
                ],
                'gross' => $calc->gross,
                'deductions' => $calc->deductions,
                'net' => $calc->net,
            ]);

            foreach ($calc->lines as $line) {
                PayrollItemLine::query()->create([
                    'payroll_item_id' => $item->id,
                    'type' => $line['type'],
                    'category' => $line['category'],
                    'label' => $line['label'],
                    'quantity' => $line['quantity'] ?? 1,
                    'rate' => $line['rate'] ?? 0,
                    'amount' => $line['amount'],
                    'origin' => $line['origin'] ?? 'formula',
                    'note' => $line['note'] ?? null,
                ]);
            }

            $totals['gross'] += $calc->gross;
            $totals['deductions'] += $calc->deductions;
            $totals['net'] += $calc->net;
        }

        $run->update([
            'total_gross' => $totals['gross'],
            'total_deductions' => $totals['deductions'],
            'total_net' => $totals['net'],
        ]);
    }
}
