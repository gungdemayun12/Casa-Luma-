<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use App\Enums\RequestStatus;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AuditLog;
use App\Models\PeriodLock;
use App\Models\Schedule;
use App\Models\Setting;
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

class CorrectionController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AttendanceCorrection::class);

        $user = $request->user();
        $filters = [
            'status' => (string) $request->query('status', ''),
            'search' => trim((string) $request->query('search', '')),
            'from' => (string) $request->query('from', CompanyTime::today()->subDays(30)->toDateString()),
            'to' => (string) $request->query('to', CompanyTime::today()->toDateString()),
        ];

        $corrections = AttendanceCorrection::query()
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
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AttendanceCorrection $correction) => [
                'id' => $correction->id,
                'work_date' => $correction->work_date->toDateString(),
                'type' => $correction->type?->value,
                'type_label' => $correction->type?->label(),
                'reason' => $correction->reason,
                'status' => $correction->status?->value,
                'status_label' => $correction->status?->label(),
                'requested_in_at' => $correction->requested_in_at?->toIso8601String(),
                'requested_out_at' => $correction->requested_out_at?->toIso8601String(),
                'employee' => $correction->employee ? [
                    ...$correction->employee->only(['id', 'name', 'employee_code']),
                    'department' => $correction->employee->department?->only(['id', 'name']),
                ] : null,
                'approver' => $correction->approver?->only(['id', 'name']),
                'approved_at' => $correction->approved_at?->toIso8601String(),
                'rejection_note' => $correction->rejection_note,
                'attachment_url' => $correction->attachment_path
                    ? URL::temporarySignedRoute('corrections.attachment', now()->addMinutes(10), ['correction' => $correction->id])
                    : null,
                'can_approve' => $user->can('approve', $correction),
            ]);

        $myEmployee = $user->employee;

        return Inertia::render('corrections/index', [
            'corrections' => $corrections,
            'filters' => $filters,
            'types' => collect(CorrectionType::cases())->map(fn (CorrectionType $type) => ['value' => $type->value, 'label' => $type->label()]),
            'statuses' => collect(CorrectionStatus::cases())->map(fn (CorrectionStatus $status) => ['value' => $status->value, 'label' => $status->label()]),
            'canRequest' => $user->can('correction.request') && $myEmployee !== null,
            'myEmployee' => $myEmployee?->only(['id', 'name']),
            'correctionWindowDays' => (int) Setting::get('correction_window_days', 7),
        ]);
    }

    public function store(Request $request, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('create', AttendanceCorrection::class);

        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Akun ini tidak terhubung dengan data karyawan.');

        // Browser time inputs send H:i; dated clients must supply an explicit ISO/SQL datetime.
        $timeRules = ['nullable', 'string', 'date_format:H:i,H:i:s,Y-m-d H:i:s,Y-m-d\\TH:i,Y-m-d\\TH:i:s,Y-m-d\\TH:i:sP,Y-m-d\\TH:i:s.uP'];
        $data = $request->validate([
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CompanyTime::today()->toDateString()],
            'type' => ['required', 'in:'.implode(',', array_column(CorrectionType::cases(), 'value'))],
            'requested_in_at' => $timeRules,
            'requested_out_at' => $timeRules,
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ]);

        $window = (int) Setting::get('correction_window_days', 7);
        $date = CompanyTime::parse($data['work_date']);
        if ($date->lessThan(CompanyTime::today()->subDays($window))) {
            return back()->withErrors(['work_date' => "Koreksi hanya dapat diajukan maksimal {$window} hari ke belakang."])->withInput();
        }

        if (PeriodLock::isLocked($date->format('Y-m'))) {
            return back()->withErrors(['work_date' => 'Periode absensi ini sudah dikunci.'])->withInput();
        }

        if ($data['type'] === 'missing_in' && empty($data['requested_in_at'])) {
            return back()->withErrors(['requested_in_at' => 'Isi jam masuk yang seharusnya.'])->withInput();
        }
        if ($data['type'] === 'missing_out' && empty($data['requested_out_at'])) {
            return back()->withErrors(['requested_out_at' => 'Isi jam pulang yang seharusnya.'])->withInput();
        }

        $duplicate = AttendanceCorrection::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $data['work_date'])
            ->where('type', $data['type'])
            ->where('status', RequestStatus::Pending->value)
            ->exists();

        if ($duplicate) {
            return back()->withErrors(['work_date' => 'Sudah ada pengajuan koreksi sejenis yang menunggu persetujuan.'])->withInput();
        }

        $day = AttendanceDay::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $data['work_date'])
            ->first();

        $requestedIn = $this->combine($data['work_date'], $data['requested_in_at'] ?? null);
        $requestedOut = $this->combine($data['work_date'], $data['requested_out_at'] ?? null);
        $shift = Schedule::query()->with('shift')
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $data['work_date'])->first()?->shift;

        // Only a scheduled overnight shift permits implicit next-day clock times.
        // Anchor checkout to the actual/corrected entry, or the scheduled start if missing.
        $overnight = $shift && $shift->endAt($data['work_date'])->toDateString() !== $data['work_date'];
        $effectiveIn = $requestedIn ?? ($day?->first_in_at ? CarbonImmutable::parse($day->getRawOriginal('first_in_at'), 'UTC') : null);
        $effectiveOut = $requestedOut ?? ($day?->last_out_at ? CarbonImmutable::parse($day->getRawOriginal('last_out_at'), 'UTC') : null);
        if ($overnight && $requestedOut && $this->isClock($data['requested_out_at'])
            && $requestedOut->lessThan($effectiveIn ?? $shift->startAt($data['work_date']))) {
            $requestedOut = $requestedOut->addDay();
            $effectiveOut = $requestedOut;
        }

        if (($requestedIn || $requestedOut) && $effectiveIn && $effectiveOut && $effectiveOut->lessThanOrEqualTo($effectiveIn)) {
            return back()->withErrors([
                $requestedOut ? 'requested_out_at' : 'requested_in_at' => 'Jam pulang harus setelah jam masuk.',
            ])->withInput();
        }

        $attachmentPath = $request->file('attachment')?->store('corrections/'.$employee->id, 'local');

        $correction = AttendanceCorrection::query()->create([
            'employee_id' => $employee->id,
            'work_date' => $data['work_date'],
            'type' => $data['type'],
            'requested_in_at' => $requestedIn?->setTimezone('UTC'),
            'requested_out_at' => $requestedOut?->setTimezone('UTC'),
            'reason' => $data['reason'],
            'attachment_path' => $attachmentPath,
            'status' => CorrectionStatus::Pending->value,
            'original_snapshot' => $day ? [
                'status' => $day->status?->value,
                'first_in_at' => $day->first_in_at?->toIso8601String(),
                'last_out_at' => $day->last_out_at?->toIso8601String(),
            ] : null,
        ]);

        AuditLog::record('correction.requested', $correction, [], [
            'work_date' => $correction->work_date->toDateString(),
            'type' => $correction->type?->value,
        ]);

        $notifier->approvers(
            $employee,
            'Koreksi absensi menunggu',
            "{$employee->name} mengajukan koreksi untuk ".$correction->work_date->translatedFormat('d M Y').'.',
            '/corrections',
            'correction',
        );

        return back()->with('success', 'Pengajuan koreksi dikirim. Persetujuan akan memberi tahu Anda.');
    }

    public function approve(Request $request, AttendanceCorrection $correction, RecalculateAttendanceDay $recalculator, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('approve', $correction);

        if ($correction->status !== CorrectionStatus::Pending) {
            return back()->with('error', 'Pengajuan ini sudah diproses.');
        }

        if (PeriodLock::isDateLocked($correction->work_date->toDateString())) {
            return back()->with('error', 'Periode absensi ini sudah dikunci. Koreksi tidak dapat disetujui.');
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $approved = StatusTransition::run($correction, [CorrectionStatus::Pending->value], CorrectionStatus::Approved->value, [
            'approved_by' => $request->user()->id,
            'approved_at' => now('UTC'),
        ], function (AttendanceCorrection $locked) use ($recalculator, $data): void {
            $day = $recalculator->execute($locked->employee, $locked->work_date->toDateString(), true);

            $locked->update(['adjusted_snapshot' => $day ? [
                'status' => $day->status?->value,
                'first_in_at' => $day->first_in_at?->toIso8601String(),
                'last_out_at' => $day->last_out_at?->toIso8601String(),
                'late_minutes' => $day->late_minutes,
                'worked_minutes' => $day->worked_minutes,
            ] : null]);

            if ($day && $locked->requested_in_at) {
                $day->adjustments()->create([
                    'correction_id' => $locked->id,
                    'field' => 'first_in_at',
                    'before_value' => $locked->original_snapshot['first_in_at'] ?? null,
                    'after_value' => $locked->requested_in_at->toIso8601String(),
                    'note' => $data['note'] ?? 'Koreksi disetujui',
                ]);
            }

            if ($day && $locked->requested_out_at) {
                $day->adjustments()->create([
                    'correction_id' => $locked->id,
                    'field' => 'last_out_at',
                    'before_value' => $locked->original_snapshot['last_out_at'] ?? null,
                    'after_value' => $locked->requested_out_at->toIso8601String(),
                    'note' => $data['note'] ?? 'Koreksi disetujui',
                ]);
            }

            AuditLog::record('correction.approved', $locked, ['status' => 'pending'], ['status' => 'approved']);
        });

        if ($approved === null) {
            return back()->with('error', 'Pengajuan ini sudah diproses oleh pengguna lain.');
        }

        $notifier->employee(
            $correction->employee,
            'Koreksi absensi disetujui',
            'Koreksi tanggal '.$correction->work_date->translatedFormat('d M Y').' telah disetujui.',
            '/attendance/mine',
            'correction',
        );

        return back()->with('success', 'Koreksi disetujui dan absensi dihitung ulang.');
    }

    public function reject(Request $request, AttendanceCorrection $correction, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('reject', $correction);

        if ($correction->status !== CorrectionStatus::Pending) {
            return back()->with('error', 'Pengajuan ini sudah diproses.');
        }

        $data = $request->validate(['rejection_note' => ['required', 'string', 'max:1000']]);

        $rejected = StatusTransition::run($correction, [CorrectionStatus::Pending->value], CorrectionStatus::Rejected->value, [
            'approved_by' => $request->user()->id,
            'approved_at' => now('UTC'),
            'rejection_note' => $data['rejection_note'],
        ], function (AttendanceCorrection $locked): void {
            AuditLog::record('correction.rejected', $locked, ['status' => 'pending'], ['status' => 'rejected']);
        });

        if ($rejected === null) {
            return back()->with('error', 'Pengajuan ini sudah diproses oleh pengguna lain.');
        }

        $notifier->employee(
            $correction->employee,
            'Koreksi absensi ditolak',
            'Koreksi tanggal '.$correction->work_date->translatedFormat('d M Y').' ditolak: '.$data['rejection_note'],
            '/corrections',
            'correction',
        );

        return back()->with('success', 'Koreksi ditolak.');
    }

    public function attachment(Request $request, AttendanceCorrection $correction)
    {
        abort_unless($request->hasValidSignature(), 403);
        $this->authorize('view', $correction);
        abort_unless($correction->attachment_path && Storage::disk('local')->exists($correction->attachment_path), 404);

        return Storage::disk('local')->response($correction->attachment_path);
    }

    private function isClock(string $time): bool
    {
        return preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time) === 1;
    }

    private function combine(string $date, ?string $time): ?CarbonImmutable
    {
        if (! $time) {
            return null;
        }

        return $this->isClock($time)
            ? CompanyTime::at($date, strlen($time) === 5 ? $time.':00' : $time)
            : CompanyTime::parse($time);
    }
}
