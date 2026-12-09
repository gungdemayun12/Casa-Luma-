<?php

namespace App\Http\Controllers;

use App\Actions\Payroll\GeneratePayrollRun;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\PeriodLock;
use App\Support\Export\Csv;
use App\Support\Export\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', PayrollRun::class);

        $user = $request->user();

        $runs = PayrollRun::query()
            ->where('company_id', $user->company_id)
            ->withCount('items')
            ->with(['creator:id,name', 'approver:id,name'])
            ->orderByDesc('period')
            ->orderByDesc('revision')
            ->get()
            ->map(fn (PayrollRun $run) => [
                'id' => $run->id,
                'period' => $run->period,
                'status' => $run->status,
                'revision' => $run->revision,
                'items_count' => $run->items_count,
                'total_gross' => $run->total_gross,
                'total_deductions' => $run->total_deductions,
                'total_net' => $run->total_net,
                'creator' => $run->creator?->only(['id', 'name']),
                'approver' => $run->approver?->only(['id', 'name']),
                'approved_at' => $run->approved_at?->toIso8601String(),
                'cancel_reason' => $run->cancel_reason,
                'parent_id' => $run->parent_id,
            ]);

        $locks = PeriodLock::query()
            ->where('company_id', $user->company_id)
            ->with(['lockedBy:id,name', 'unlockedBy:id,name'])
            ->orderByDesc('period')
            ->get()
            ->map(fn (PeriodLock $lock) => [
                'id' => $lock->id,
                'period' => $lock->period,
                'status' => $lock->status,
                'locked_at' => $lock->locked_at?->toIso8601String(),
                'locked_by' => $lock->lockedBy?->only(['id', 'name']),
                'unlock_reason' => $lock->unlock_reason,
            ]);

        $periods = collect(range(0, 5))->map(function (int $offset) {
            $date = now('UTC')->startOfMonth()->subMonths($offset);

            return ['value' => $date->format('Y-m'), 'label' => $date->translatedFormat('F Y')];
        })->all();

        return Inertia::render('payroll/index', [
            'runs' => $runs,
            'locks' => $locks,
            'periods' => $periods,
            'settings' => PayrollSetting::current()->only([
                'hours_per_day', 'late_factor', 'overtime_weekday_factor',
                'overtime_holiday_factor', 'overtime_day_off_factor', 'rounding',
                'attendance_allowance', 'late_threshold_minutes',
            ]),
            'permissions' => [
                'manage' => $user->can('payroll.manage'),
                'approve' => $user->can('payroll.approve'),
                'export' => $user->can('payroll.export'),
                'lock' => $user->can('period.lock'),
                'unlock' => $user->can('period.unlock'),
                'settings' => $user->can('settings.manage'),
            ],
        ]);
    }

    public function store(Request $request, GeneratePayrollRun $generator): RedirectResponse
    {
        $this->authorize('create', PayrollRun::class);

        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $run = $generator->execute($data['period'], $request->user());

        return redirect()->route('payroll.show', $run)->with('success', 'Payroll draf dibuat. Tinjau rincian sebelum mengajukan.');
    }

    public function show(Request $request, PayrollRun $payroll): Response
    {
        $this->authorize('view', $payroll);

        $search = trim((string) $request->query('search', ''));
        $payroll->load(['creator:id,name', 'approver:id,name']);

        $items = PayrollItem::query()
            ->with(['employee:id,name,employee_code,department_id,position_id', 'employee.department:id,name', 'lines'])
            ->where('payroll_run_id', $payroll->id)
            ->when($search !== '', fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('name', 'like', '%'.$search.'%')->orWhere('employee_code', 'like', '%'.$search.'%')))
            ->orderBy('id')
            ->get()
            ->map(fn (PayrollItem $item) => [
                'id' => $item->id,
                'employee' => $item->employee ? [
                    ...$item->employee->only(['id', 'name', 'employee_code']),
                    'department' => $item->employee->department?->only(['id', 'name']),
                    'position' => $item->employee->position?->only(['id', 'name']),
                ] : null,
                'gross' => $item->gross,
                'deductions' => $item->deductions,
                'net' => $item->net,
                'snapshot' => $item->attendance_snapshot,
                'lines' => $item->lines->map(fn ($line) => [
                    'id' => $line->id,
                    'type' => $line->type,
                    'category' => $line->category,
                    'label' => $line->label,
                    'quantity' => (float) $line->quantity,
                    'rate' => $line->rate,
                    'amount' => $line->amount,
                    'origin' => $line->origin,
                    'note' => $line->note,
                ]),
            ]);

        $user = $request->user();

        return Inertia::render('payroll/show', [
            'run' => [
                'id' => $payroll->id,
                'period' => $payroll->period,
                'status' => $payroll->status,
                'revision' => $payroll->revision,
                'total_gross' => $payroll->total_gross,
                'total_deductions' => $payroll->total_deductions,
                'total_net' => $payroll->total_net,
                'created_by' => $payroll->created_by,
                'creator' => $payroll->creator?->only(['id', 'name']),
                'approver' => $payroll->approver?->only(['id', 'name']),
                'approved_at' => $payroll->approved_at?->toIso8601String(),
                'cancel_reason' => $payroll->cancel_reason,
            ],
            'items' => $items,
            'search' => $search,
            'can' => [
                'update' => $user->can('update', $payroll),
                'approve' => $user->can('approve', $payroll),
                'export' => $user->can('payroll.export'),
                'cancel' => $user->can('payroll.manage') && $payroll->status === 'approved',
            ],
        ]);
    }

    public function recalculate(Request $request, PayrollRun $payroll, GeneratePayrollRun $generator): RedirectResponse
    {
        $this->authorize('update', $payroll);

        $generator->recalculate($payroll, $request->user());

        return back()->with('success', 'Payroll dihitung ulang dari data absensi terbaru.');
    }

    public function submit(Request $request, PayrollRun $payroll, GeneratePayrollRun $generator): RedirectResponse
    {
        $this->authorize('update', $payroll);

        $generator->submit($payroll, $request->user());

        return back()->with('success', 'Payroll diajukan untuk persetujuan.');
    }

    public function approve(Request $request, PayrollRun $payroll, GeneratePayrollRun $generator): RedirectResponse
    {
        $this->authorize('approve', $payroll);

        $generator->approve($payroll, $request->user());

        return back()->with('success', 'Payroll disetujui. Run ini tidak dapat dihitung ulang.');
    }

    public function cancel(Request $request, PayrollRun $payroll, GeneratePayrollRun $generator): RedirectResponse
    {
        $this->authorize('view', $payroll);
        abort_unless($request->user()->can('payroll.manage') && $payroll->status === 'approved', 403);

        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);

        $revision = $generator->cancelApproval($payroll, $request->user(), $data['reason']);

        return redirect()->route('payroll.show', $revision)->with('success', 'Persetujuan dibatalkan. Revisi baru dibuat sebagai draf.');
    }

    public function export(Request $request, PayrollRun $payroll)
    {
        $this->authorize('view', $payroll);
        abort_unless($request->user()->can('payroll.export'), 403);

        $format = strtolower((string) $request->query('format', 'csv'));

        $items = PayrollItem::query()
            ->with(['employee:id,name,employee_code,bank_name,bank_account_number', 'employee.department:id,name', 'employee.position:id,name'])
            ->where('payroll_run_id', $payroll->id)
            ->orderBy('id')
            ->get();

        $headers = [
            'Periode', 'Kode karyawan', 'Nama', 'Departemen', 'Jabatan',
            'Hari kerja', 'Hari prorata', 'Telat (menit)', 'Lembur (menit)', 'Absen (hari)', 'Cuti tak dibayar',
            'Bank', 'No. rekening', 'Bruto', 'Potongan', 'Neto', 'Status', 'Revisi',
        ];
        $rows = $items->map(function (PayrollItem $item) use ($payroll) {
            $attendance = $item->attendance_snapshot ?? [];
            $salary = $item->salary_snapshot ?? [];
            $overtimeRaw = $attendance['overtime_minutes'] ?? 0;
            $overtime = is_array($overtimeRaw) ? array_sum(array_map('intval', $overtimeRaw)) : (int) $overtimeRaw;

            return [
                $payroll->period,
                $salary['employee_code'] ?? $item->employee?->employee_code,
                $salary['name'] ?? $item->employee?->name,
                $salary['department'] ?? $item->employee?->department?->name,
                $salary['position'] ?? $item->employee?->position?->name,
                (int) ($attendance['working_days'] ?? 0),
                (int) ($attendance['entitled_days'] ?? 0),
                (int) ($attendance['late_minutes'] ?? 0),
                $overtime,
                (int) ($attendance['absent_days'] ?? 0),
                (int) ($attendance['unpaid_leave_days'] ?? 0),
                $item->employee?->bank_name,
                $item->employee?->bank_account_number,
                $item->gross,
                $item->deductions,
                $item->net,
                strtoupper($payroll->status),
                $payroll->revision,
            ];
        });

        AuditLog::record('payroll.exported', $payroll, [], ['format' => $format, 'items' => $items->count()]);

        if ($format === 'excel') {
            return Excel::stream(
                'Rekap Payroll '.$payroll->period,
                'Revisi '.$payroll->revision.' · Status '.strtoupper($payroll->status),
                $headers,
                $rows,
                'payroll-'.$payroll->period.'-r'.$payroll->revision.'.xls',
                ['string', 'string', 'string', 'string', 'string', 'number', 'number', 'number', 'number', 'number', 'number', 'string', 'string', 'currency', 'currency', 'currency', 'string', 'number'],
            );
        }

        return Csv::stream(
            $headers,
            $rows,
            'payroll-'.$payroll->period.'-r'.$payroll->revision.'.csv',
        );
    }

    public function exportBank(Request $request, PayrollRun $payroll)
    {
        $this->authorize('view', $payroll);
        abort_unless($request->user()->can('payroll.export'), 403);

        $format = strtolower((string) $request->query('format', 'csv'));

        $items = PayrollItem::query()
            ->with(['employee:id,name,employee_code,bank_name,bank_account_number', 'employee.department:id,name'])
            ->where('payroll_run_id', $payroll->id)
            ->orderBy('id')
            ->get();

        $headers = ['Kode karyawan', 'Nama', 'Departemen', 'Bank', 'Nomor rekening', 'Nominal neto', 'Berita transfer', 'Periode', 'Revisi'];
        $rows = $items->map(fn (PayrollItem $item) => [
            $item->employee?->employee_code,
            $item->employee?->name,
            $item->employee?->department?->name,
            $item->employee?->bank_name ?? 'Belum diisi',
            $item->employee?->bank_account_number ?? 'Belum diisi',
            $item->net,
            'Gaji '.$payroll->period.' '.($item->employee?->name ?? ''),
            $payroll->period,
            $payroll->revision,
        ]);

        AuditLog::record('payroll.bank_exported', $payroll, [], ['format' => $format, 'items' => $items->count()]);

        if ($format === 'excel') {
            return Excel::stream(
                'Daftar Transfer Bank Payroll '.$payroll->period,
                'Revisi '.$payroll->revision.' · Status '.strtoupper($payroll->status),
                $headers,
                $rows,
                'transfer-bank-'.$payroll->period.'-r'.$payroll->revision.'.xls',
                ['string', 'string', 'string', 'string', 'string', 'currency', 'string', 'string', 'number'],
            );
        }

        return Csv::stream(
            $headers,
            $rows,
            'transfer-bank-'.$payroll->period.'-r'.$payroll->revision.'.csv',
        );
    }

    public function payslip(Request $request, PayrollRun $payroll, Employee $employee)
    {
        $user = $request->user();

        // Company boundary and release state are decided by the policy, never by
        // a bare permission check in the controller.
        $this->authorize('payslip', [$payroll, $employee->id]);
        abort_unless(in_array($payroll->status, ['approved', 'pending', 'draft'], true), 404);

        $item = PayrollItem::query()
            ->with(['employee.department', 'employee.position', 'lines'])
            ->where('payroll_run_id', $payroll->id)
            ->where('employee_id', $employee->id)
            ->firstOrFail();

        AuditLog::record('payroll.payslip_viewed', $payroll, [], [
            'employee_id' => $employee->id,
            'own' => $user->employee?->id === $employee->id,
        ]);

        $pdf = Pdf::loadView('payslips.pdf', [
            'run' => $payroll,
            'item' => $item,
            'company' => Company::current(),
        ])->setPaper('a4');

        return $pdf->download('slip-'.$payroll->period.'-'.$employee->employee_code.'.pdf');
    }
}
