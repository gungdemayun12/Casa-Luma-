<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Enums\RequestStatus;
use App\Models\AuditLog;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PeriodLock;
use App\Support\Access\DataScope;
use App\Support\Notify\WorkflowNotifier;
use App\Support\Time\CompanyTime;
use App\Support\Workflow\StatusTransition;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class LeaveController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', LeaveRequest::class);

        $user = $request->user();
        $filters = [
            'status' => (string) $request->query('status', ''),
            'search' => trim((string) $request->query('search', '')),
            'from' => (string) $request->query('from', CompanyTime::today()->startOfYear()->toDateString()),
            'to' => (string) $request->query('to', CompanyTime::today()->addYear()->endOfYear()->toDateString()),
        ];

        $requests = LeaveRequest::query()
            ->with([
                'employee:id,name,employee_code,company_id,manager_id,department_id',
                'employee.department:id,name',
                'leaveType:id,name,color,is_paid',
                'approver:id,name',
            ])
            ->when(DataScope::employeeIds($user) !== [], fn ($q) => $q->whereIn('employee_id', DataScope::employeeIds($user)))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $q->whereHas('employee', fn ($e) => $e->where('name', 'like', $term)->orWhere('employee_code', 'like', $term));
            })
            ->whereDate('start_date', '<=', $filters['to'])
            ->whereDate('end_date', '>=', $filters['from'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (LeaveRequest $leave) => [
                'id' => $leave->id,
                'start_date' => $leave->start_date->toDateString(),
                'end_date' => $leave->end_date->toDateString(),
                'days' => $leave->days(),
                'reason' => $leave->reason,
                'status' => $leave->status?->value,
                'status_label' => $leave->status?->label(),
                'leave_type' => $leave->leaveType?->only(['id', 'name', 'color', 'is_paid']),
                'employee' => $leave->employee ? [
                    ...$leave->employee->only(['id', 'name', 'employee_code']),
                    'department' => $leave->employee->department?->only(['id', 'name']),
                ] : null,
                'approver' => $leave->approver?->only(['id', 'name']),
                'approved_at' => $leave->approved_at?->toIso8601String(),
                'rejection_note' => $leave->rejection_note,
                'attachment_url' => $leave->attachment_path
                    ? URL::temporarySignedRoute('leave.attachment', now()->addMinutes(10), ['leave' => $leave->id])
                    : null,
                'can_approve' => $user->can('approve', $leave),
                'can_cancel' => $leave->employee_id === $user->employee?->id && $leave->status === RequestStatus::Pending,
            ]);

        $summary = [
            'pending' => LeaveRequest::query()
                ->when(DataScope::employeeIds($user) !== [], fn ($q) => $q->whereIn('employee_id', DataScope::employeeIds($user)))
                ->where('status', RequestStatus::Pending->value)
                ->count(),
            'approved_days_this_year' => LeaveRequest::query()
                ->when(DataScope::employeeIds($user) !== [], fn ($q) => $q->whereIn('employee_id', DataScope::employeeIds($user)))
                ->where('status', RequestStatus::Approved->value)
                ->whereYear('start_date', CompanyTime::today()->year)
                ->get()
                ->sum(fn (LeaveRequest $leave) => $leave->days()),
        ];

        return Inertia::render('leave/index', [
            'requests' => $requests,
            'filters' => $filters,
            'summary' => $summary,
            'leaveTypes' => LeaveType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'requires_attachment', 'is_paid', 'color']),
            'canRequest' => $user->can('leave.request') && $user->employee !== null,
        ]);
    }

    public function store(Request $request, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('create', LeaveRequest::class);

        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Akun ini tidak terhubung dengan data karyawan.');

        $data = $request->validate([
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ]);

        $type = LeaveType::query()->where('is_active', true)->findOrFail($data['leave_type_id']);
        $start = CarbonImmutable::parse($data['start_date']);
        $end = CarbonImmutable::parse($data['end_date']);
        $days = (int) $start->diffInDays($end) + 1;

        if ($days > 60) {
            return back()->withErrors(['end_date' => 'Satu pengajuan cuti maksimal 60 hari.'])->withInput();
        }

        if ($type->requires_attachment && ! $request->hasFile('attachment')) {
            return back()->withErrors(['attachment' => 'Jenis cuti ini mewajibkan lampiran.'])->withInput();
        }

        if (PeriodLock::lockedMonthInRange($start->toDateString(), $end->toDateString()) !== null) {
            return back()->withErrors(['start_date' => 'Periode cuti sudah dikunci.'])->withInput();
        }

        $overlap = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [RequestStatus::Pending->value, RequestStatus::Approved->value])
            ->whereDate('start_date', '<=', $data['end_date'])
            ->whereDate('end_date', '>=', $data['start_date'])
            ->exists();

        if ($overlap) {
            return back()->withErrors(['start_date' => 'Tanggal ini beririsan dengan pengajuan cuti lain.'])->withInput();
        }

        $attachmentPath = $request->file('attachment')?->store('leave/'.$employee->id, 'local');

        $leave = LeaveRequest::query()->create([
            'employee_id' => $employee->id,
            'leave_type_id' => $type->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'reason' => $data['reason'],
            'attachment_path' => $attachmentPath,
            'status' => RequestStatus::Pending->value,
        ]);

        AuditLog::record('leave.requested', $leave, [], [
            'start_date' => $leave->start_date->toDateString(),
            'end_date' => $leave->end_date->toDateString(),
            'days' => $days,
        ]);

        $notifier->approvers(
            $employee,
            'Pengajuan cuti menunggu',
            "{$employee->name} mengajukan {$days} hari {$type->name}.",
            '/leave',
            'leave',
        );

        return back()->with('success', 'Pengajuan cuti dikirim.');
    }

    public function approve(Request $request, LeaveRequest $leave, RecalculateAttendanceDay $recalculator, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('approve', $leave);

        if ($leave->status !== RequestStatus::Pending) {
            return back()->with('error', 'Pengajuan ini sudah diproses.');
        }

        $lockedMonth = PeriodLock::lockedMonthInRange(
            $leave->start_date->toDateString(),
            $leave->end_date->toDateString(),
        );

        if ($lockedMonth !== null) {
            return back()->with('error', "Periode {$lockedMonth} sudah dikunci. Cuti tidak dapat disetujui.");
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $approved = StatusTransition::run($leave, [RequestStatus::Pending->value], RequestStatus::Approved->value, [
            'approved_by' => $request->user()->id,
            'approved_at' => now('UTC'),
        ], function (LeaveRequest $locked) use ($recalculator): void {
            $cursor = CarbonImmutable::parse($locked->start_date);
            $end = CarbonImmutable::parse($locked->end_date);
            while ($cursor->lessThanOrEqualTo($end)) {
                $recalculator->execute($locked->employee, $cursor->toDateString(), true);
                $cursor = $cursor->addDay();
            }

            AuditLog::record('leave.approved', $locked, ['status' => 'pending'], ['status' => 'approved']);
        });

        if ($approved === null) {
            return $this->decisionConflict('Pengajuan ini sudah diproses oleh pengguna lain.');
        }

        $notifier->employee(
            $leave->employee,
            'Cuti disetujui',
            'Pengajuan cuti '.$leave->start_date->translatedFormat('d M').' - '.$leave->end_date->translatedFormat('d M Y').' disetujui.',
            '/leave',
            'leave',
        );

        return back()->with('success', 'Cuti disetujui dan absensi diperbarui.');
    }

    public function reject(Request $request, LeaveRequest $leave, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('reject', $leave);

        if ($leave->status !== RequestStatus::Pending) {
            return back()->with('error', 'Pengajuan ini sudah diproses.');
        }

        $data = $request->validate(['rejection_note' => ['required', 'string', 'max:1000']]);

        $rejected = StatusTransition::run($leave, [RequestStatus::Pending->value], RequestStatus::Rejected->value, [
            'approved_by' => $request->user()->id,
            'approved_at' => now('UTC'),
            'rejection_note' => $data['rejection_note'],
        ], function (LeaveRequest $locked): void {
            AuditLog::record('leave.rejected', $locked, ['status' => 'pending'], ['status' => 'rejected']);
        });

        if ($rejected === null) {
            return $this->decisionConflict('Pengajuan ini sudah diproses oleh pengguna lain.');
        }

        $notifier->employee($leave->employee, 'Cuti ditolak', 'Pengajuan cuti ditolak: '.$data['rejection_note'], '/leave', 'leave');

        return back()->with('success', 'Pengajuan cuti ditolak.');
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($leave->employee_id === $request->user()->employee?->id, 403);

        if ($leave->status !== RequestStatus::Pending) {
            return back()->with('error', 'Hanya pengajuan yang menunggu dapat dibatalkan.');
        }

        $cancelled = StatusTransition::run($leave, [RequestStatus::Pending->value], RequestStatus::Cancelled->value, [], function (LeaveRequest $locked): void {
            AuditLog::record('leave.cancelled', $locked, ['status' => 'pending'], ['status' => 'cancelled']);
        });

        if ($cancelled === null) {
            return $this->decisionConflict('Pengajuan ini sudah diproses oleh pengguna lain.');
        }

        return back()->with('success', 'Pengajuan cuti dibatalkan.');
    }

    private function decisionConflict(string $message): RedirectResponse
    {
        return back()->with('error', $message);
    }

    public function attachment(Request $request, LeaveRequest $leave)
    {
        abort_unless($request->hasValidSignature(), 403);
        $this->authorize('view', $leave);
        abort_unless($leave->attachment_path && Storage::disk('local')->exists($leave->attachment_path), 404);

        return Storage::disk('local')->response($leave->attachment_path);
    }
}
