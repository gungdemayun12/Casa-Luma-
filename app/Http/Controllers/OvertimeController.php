<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Enums\DayType;
use App\Enums\RequestStatus;
use App\Models\AuditLog;
use App\Models\OvertimeRequest;
use App\Models\PeriodLock;
use App\Support\Access\DataScope;
use App\Support\Notify\WorkflowNotifier;
use App\Support\Time\CompanyTime;
use App\Support\Workflow\StatusTransition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class OvertimeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', OvertimeRequest::class);

        $user = $request->user();
        $filters = [
            'status' => (string) $request->query('status', ''),
            'search' => trim((string) $request->query('search', '')),
            'from' => (string) $request->query('from', CompanyTime::today()->subDays(30)->toDateString()),
            'to' => (string) $request->query('to', CompanyTime::today()->addMonths(3)->endOfMonth()->toDateString()),
        ];

        $requests = OvertimeRequest::query()
            ->with([
                'employee:id,name,employee_code,company_id,manager_id,department_id',
                'employee.department:id,name',
                'approver:id,name',
            ])
            ->when(DataScope::employeeIds($user) !== [], fn ($q) => $q->whereIn('employee_id', DataScope::employeeIds($user)))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $q->whereHas('employee', fn ($e) => $e->where('name', 'like', $term)->orWhere('employee_code', 'like', $term));
            })
            ->whereDate('work_date', '>=', $filters['from'])
            ->whereDate('work_date', '<=', $filters['to'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (OvertimeRequest $overtime) => [
                'id' => $overtime->id,
                'work_date' => $overtime->work_date->toDateString(),
                'planned_minutes' => $overtime->planned_minutes,
                'approved_minutes' => $overtime->approved_minutes,
                'day_type' => $overtime->day_type?->value,
                'day_type_label' => $overtime->day_type?->label(),
                'reason' => $overtime->reason,
                'status' => $overtime->status?->value,
                'status_label' => $overtime->status?->label(),
                'employee' => $overtime->employee ? [
                    ...$overtime->employee->only(['id', 'name', 'employee_code']),
                    'department' => $overtime->employee->department?->only(['id', 'name']),
                ] : null,
                'approver' => $overtime->approver?->only(['id', 'name']),
                'approved_at' => $overtime->approved_at?->toIso8601String(),
                'rejection_note' => $overtime->rejection_note,
                'can_approve' => $user->can('approve', $overtime),
                'can_cancel' => $overtime->employee_id === $user->employee?->id && $overtime->status === RequestStatus::Pending,
            ]);

        return Inertia::render('overtime/index', [
            'requests' => $requests,
            'filters' => $filters,
            'dayTypes' => collect(DayType::cases())->map(fn (DayType $type) => ['value' => $type->value, 'label' => $type->label()]),
            'canRequest' => $user->can('overtime.request') && $user->employee !== null,
            'summary' => [
                'pending' => OvertimeRequest::query()
                    ->when(DataScope::employeeIds($user) !== [], fn ($q) => $q->whereIn('employee_id', DataScope::employeeIds($user)))
                    ->where('status', RequestStatus::Pending->value)
                    ->count(),
                'approved_minutes' => (int) OvertimeRequest::query()
                    ->when(DataScope::employeeIds($user) !== [], fn ($q) => $q->whereIn('employee_id', DataScope::employeeIds($user)))
                    ->where('status', RequestStatus::Approved->value)
                    ->whereDate('work_date', '>=', $filters['from'])
                    ->whereDate('work_date', '<=', $filters['to'])
                    ->sum('approved_minutes'),
            ],
        ]);
    }

    public function store(Request $request, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('create', OvertimeRequest::class);

        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Akun ini tidak terhubung dengan data karyawan.');

        $data = $request->validate([
            'work_date' => ['required', 'date'],
            'planned_minutes' => ['required', 'integer', 'min:30', 'max:720'],
            'day_type' => ['required', 'in:workday,holiday,day_off'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        if (PeriodLock::isLocked(Carbon::parse($data['work_date'])->format('Y-m'))) {
            return back()->withErrors(['work_date' => 'Periode ini sudah dikunci.'])->withInput();
        }

        $duplicate = OvertimeRequest::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $data['work_date'])
            ->whereIn('status', [RequestStatus::Pending->value, RequestStatus::Approved->value])
            ->exists();

        if ($duplicate) {
            return back()->withErrors(['work_date' => 'Sudah ada pengajuan lembur aktif pada tanggal ini.'])->withInput();
        }

        $overtime = OvertimeRequest::query()->create([
            'employee_id' => $employee->id,
            'work_date' => $data['work_date'],
            'planned_minutes' => $data['planned_minutes'],
            'day_type' => $data['day_type'],
            'reason' => $data['reason'],
            'status' => RequestStatus::Pending->value,
        ]);

        AuditLog::record('overtime.requested', $overtime, [], [
            'work_date' => $overtime->work_date->toDateString(),
            'planned_minutes' => $overtime->planned_minutes,
        ]);

        $notifier->approvers(
            $employee,
            'Pengajuan lembur menunggu',
            "{$employee->name} mengajukan {$data['planned_minutes']} menit lembur pada ".$overtime->work_date->translatedFormat('d M Y').'.',
            '/overtime',
            'overtime',
        );

        return back()->with('success', 'Pengajuan lembur dikirim.');
    }

    public function approve(Request $request, OvertimeRequest $overtime, RecalculateAttendanceDay $recalculator, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('approve', $overtime);

        if ($overtime->status !== RequestStatus::Pending) {
            return back()->with('error', 'Pengajuan ini sudah diproses.');
        }

        if (PeriodLock::isDateLocked($overtime->work_date->toDateString())) {
            return back()->with('error', 'Periode absensi ini sudah dikunci. Lembur tidak dapat disetujui.');
        }

        $data = $request->validate([
            'approved_minutes' => ['required', 'integer', 'min:30', 'max:720'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['approved_minutes'] > $overtime->planned_minutes) {
            return back()->withErrors(['approved_minutes' => 'Menit disetujui tidak boleh melebihi pengajuan.'])->withInput();
        }

        $approved = StatusTransition::run($overtime, [RequestStatus::Pending->value], RequestStatus::Approved->value, [
            'approved_minutes' => $data['approved_minutes'],
            'approved_by' => $request->user()->id,
            'approved_at' => now('UTC'),
        ], function (OvertimeRequest $locked) use ($data, $recalculator): void {
            $recalculator->execute($locked->employee, $locked->work_date->toDateString(), true);

            AuditLog::record('overtime.approved', $locked, ['status' => 'pending'], [
                'status' => 'approved',
                'approved_minutes' => $data['approved_minutes'],
            ]);
        });

        if ($approved === null) {
            return back()->with('error', 'Pengajuan ini sudah diproses oleh pengguna lain.');
        }

        $notifier->employee(
            $overtime->employee,
            'Lembur disetujui',
            "Lembur {$data['approved_minutes']} menit pada ".$overtime->work_date->translatedFormat('d M Y').' disetujui.',
            '/overtime',
            'overtime',
        );

        return back()->with('success', 'Lembur disetujui.');
    }

    public function reject(Request $request, OvertimeRequest $overtime, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('reject', $overtime);

        if ($overtime->status !== RequestStatus::Pending) {
            return back()->with('error', 'Pengajuan ini sudah diproses.');
        }

        $data = $request->validate(['rejection_note' => ['required', 'string', 'max:1000']]);

        $rejected = StatusTransition::run($overtime, [RequestStatus::Pending->value], RequestStatus::Rejected->value, [
            'approved_by' => $request->user()->id,
            'approved_at' => now('UTC'),
            'rejection_note' => $data['rejection_note'],
        ], function (OvertimeRequest $locked): void {
            AuditLog::record('overtime.rejected', $locked, ['status' => 'pending'], ['status' => 'rejected']);
        });

        if ($rejected === null) {
            return back()->with('error', 'Pengajuan ini sudah diproses oleh pengguna lain.');
        }

        $notifier->employee($overtime->employee, 'Lembur ditolak', 'Pengajuan lembur ditolak: '.$data['rejection_note'], '/overtime', 'overtime');

        return back()->with('success', 'Pengajuan lembur ditolak.');
    }

    public function cancel(Request $request, OvertimeRequest $overtime): RedirectResponse
    {
        abort_unless($overtime->employee_id === $request->user()->employee?->id, 403);

        if ($overtime->status !== RequestStatus::Pending) {
            return back()->with('error', 'Hanya pengajuan yang menunggu dapat dibatalkan.');
        }

        $cancelled = StatusTransition::run($overtime, [RequestStatus::Pending->value], RequestStatus::Cancelled->value, [], function (OvertimeRequest $locked): void {
            AuditLog::record('overtime.cancelled', $locked, ['status' => 'pending'], ['status' => 'cancelled']);
        });

        if ($cancelled === null) {
            return back()->with('error', 'Pengajuan ini sudah diproses oleh pengguna lain.');
        }

        return back()->with('success', 'Pengajuan lembur dibatalkan.');
    }
}
