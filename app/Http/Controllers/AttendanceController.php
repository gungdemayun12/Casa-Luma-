<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PeriodLock;
use App\Models\Schedule;
use App\Support\Access\DataScope;
use App\Support\Time\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AttendanceDay::class);

        $user = $request->user();
        $filters = [
            'from' => (string) $request->query('from', CompanyTime::today()->startOfMonth()->toDateString()),
            'to' => (string) $request->query('to', CompanyTime::today()->toDateString()),
            'department' => $request->query('department'),
            'status' => (string) $request->query('status', ''),
            'trust' => (string) $request->query('trust', ''),
            'search' => trim((string) $request->query('search', '')),
        ];

        $query = AttendanceDay::query()
            ->with([
                'employee:id,name,employee_code,department_id,position_id',
                'employee.department:id,name',
                'schedule.shift:id,name,start_time,end_time,color',
            ])
            ->when(DataScope::employeeIds($user) !== [], fn ($q) => $q->whereIn('employee_id', DataScope::employeeIds($user)))
            ->whereDate('work_date', '>=', $filters['from'])
            ->whereDate('work_date', '<=', $filters['to'])
            ->when($filters['department'], fn ($q, $department) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $department)))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['trust'] !== '', fn ($q) => $q->where('trust_level', $filters['trust']))
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $q->whereHas('employee', fn ($e) => $e->where('name', 'like', $term)->orWhere('employee_code', 'like', $term));
            });

        // Aggregate the full filtered result without hydrating attendance models.
        $summary = [
            'total' => 0,
            'counts' => array_fill_keys(array_map(fn ($s) => $s->value, AttendanceStatus::cases()), 0),
            'late_minutes' => 0,
            'overtime_minutes' => 0,
            'worked_minutes' => 0,
            'exceptions' => 0,
            'unreviewed' => 0,
        ];

        $aggregated = (clone $query)->toBase()
            ->selectRaw('status, count(*) as total, sum(late_minutes) as late, sum(overtime_minutes) as overtime, sum(worked_minutes) as worked, sum(case when reviewed_at is null then 1 else 0 end) as unreviewed')
            ->groupBy('status')
            ->get();

        foreach ($aggregated as $row) {
            $summary['counts'][$row->status] = (int) $row->total;
            $summary['total'] += (int) $row->total;
            $summary['late_minutes'] += (int) $row->late;
            $summary['overtime_minutes'] += (int) $row->overtime;
            $summary['worked_minutes'] += (int) $row->worked;
            $summary['unreviewed'] += (int) $row->unreviewed;
        }

        $summary['exceptions'] = (clone $query)->toBase()
            ->where(function ($q) {
                $q->whereNull('trust_level')->orWhere('trust_level', '!=', 'verified');
                foreach (['missing_out', 'off_schedule', 'outside_geofence', 'unregistered_device'] as $flag) {
                    $q->orWhereJsonContains('flags', $flag);
                }
            })
            ->count();

        $days = (clone $query)
            ->orderByDesc('work_date')
            ->orderBy('employee_id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AttendanceDay $day) => $this->daySummary($day));

        return Inertia::render('attendance/index', [
            'days' => $days,
            'filters' => $filters,
            'summary' => $summary,
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => collect(AttendanceStatus::cases())->map(fn (AttendanceStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'tone' => $status->tone(),
            ]),
            'canReview' => $user->can('attendance.review'),
            'canExport' => $user->can('report.export'),
        ]);
    }

    public function board(Request $request): Response
    {
        $this->authorize('viewAny', AttendanceDay::class);

        $user = $request->user();
        $date = (string) $request->query('date', CompanyTime::today()->toDateString());
        $department = $request->query('department');
        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', '');

        $employees = Employee::query()
            ->with(['department:id,name', 'position:id,name'])
            ->visibleTo($user)
            ->where('status', 'active')
            ->when($department, fn ($q, $id) => $q->where('department_id', $id))
            ->when($search !== '', function ($q) use ($search) {
                $term = '%'.$search.'%';
                $q->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('employee_code', 'like', $term));
            })
            ->orderBy('name')
            ->get();

        $employeeIds = $employees->pluck('id');

        $schedules = Schedule::query()
            ->with('shift:id,name,start_time,end_time,color', 'workLocation:id,name')
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', $date)
            ->where('status', 'published')
            ->get()
            ->keyBy('employee_id');

        $days = AttendanceDay::query()
            ->with(['punches' => fn ($q) => $q->orderBy('punched_at')])
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', $date)
            ->get()
            ->keyBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($schedules, $days) {
            $schedule = $schedules->get($employee->id);
            $day = $days->get($employee->id);

            return [
                'employee' => $employee->only(['id', 'name', 'employee_code']),
                'department' => $employee->department?->only(['id', 'name']),
                'schedule' => $schedule ? [
                    'id' => $schedule->id,
                    'status' => $schedule->status,
                    'shift' => $schedule->shift ? [
                        ...$schedule->shift->only(['id', 'name', 'color']),
                        'start_time' => substr((string) $schedule->shift->start_time, 0, 5),
                        'end_time' => substr((string) $schedule->shift->end_time, 0, 5),
                    ] : null,
                    'location' => $schedule->workLocation?->only(['id', 'name']),
                ] : null,
                'day' => $day ? $this->daySummary($day) : null,
            ];
        });

        $counts = [
            'total' => $rows->count(),
            'present' => $rows->filter(fn ($row) => in_array($row['day']['status'] ?? null, ['present', 'late'], true))->count(),
            'late' => $rows->filter(fn ($row) => ($row['day']['status'] ?? null) === 'late')->count(),
            'absent' => $rows->filter(fn ($row) => ($row['day']['status'] ?? null) === 'absent')->count(),
            'on_leave' => $rows->filter(fn ($row) => ($row['day']['status'] ?? null) === 'on_leave')->count(),
            'not_yet' => $rows->filter(fn ($row) => $row['day'] === null && $row['schedule'] !== null)->count(),
        ];

        $sortedRows = $rows
            ->when($statusFilter !== '', function ($collection) use ($statusFilter) {
                return $collection->filter(function (array $row) use ($statusFilter) {
                    $status = $row['day']['status'] ?? ($row['schedule'] ? 'not_yet' : 'off_schedule');
                    if ($statusFilter === 'blocked' || $statusFilter === 'review') {
                        return ($row['day']['trust_level'] ?? null) === $statusFilter;
                    }

                    return $status === $statusFilter;
                });
            })
            ->sortBy(function (array $row) {
                $status = $row['day']['status'] ?? ($row['schedule'] ? 'not_yet' : 'off_schedule');
                $trust = $row['day']['trust_level'] ?? null;

                return match (true) {
                    $status === 'not_yet' => 0,
                    $trust === 'blocked' => 1,
                    $trust === 'review' => 2,
                    $status === 'late' => 3,
                    $status === 'absent' => 4,
                    default => 5,
                };
            })
            ->values();

        return Inertia::render('attendance/board', [
            'date' => $date,
            'rows' => $sortedRows,
            'counts' => $counts,
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['department' => $department, 'search' => $search, 'status' => $statusFilter],
            'canReview' => $user->can('attendance.review'),
        ]);
    }

    public function show(Request $request, AttendanceDay $attendance): Response
    {
        $this->authorize('view', $attendance);

        $attendance->load([
            'employee.department:id,name',
            'employee.position:id,name',
            'employee.workLocation:id,name,latitude,longitude,radius_m,mode',
            'schedule.shift',
            'schedule.workLocation:id,name',
            'punches' => fn ($q) => $q->orderBy('punched_at'),
            'adjustments',
        ]);

        $corrections = AttendanceCorrection::query()
            ->with('approver:id,name')
            ->where('employee_id', $attendance->employee_id)
            ->whereDate('work_date', $attendance->work_date)
            ->orderByDesc('created_at')
            ->get();

        $canViewSelfie = $request->user()->can('selfie.view') && DataScope::canSeeEmployee($request->user(), $attendance->employee);

        return Inertia::render('attendance/show', [
            'day' => [
                ...$this->daySummary($attendance),
                'employee' => [
                    ...$attendance->employee->only(['id', 'name', 'employee_code']),
                    'department' => $attendance->employee->department?->only(['id', 'name']),
                    'position' => $attendance->employee->position?->only(['id', 'name']),
                    'work_location' => $attendance->employee->workLocation?->only(['id', 'name', 'latitude', 'longitude', 'radius_m', 'mode']),
                ],
                'schedule' => $attendance->schedule ? [
                    'id' => $attendance->schedule->id,
                    'status' => $attendance->schedule->status,
                    'shift' => $attendance->schedule->shift ? [
                        ...$attendance->schedule->shift->only(['id', 'name', 'color', 'break_minutes', 'late_tolerance_minutes', 'early_leave_tolerance_minutes']),
                        'start_time' => substr((string) $attendance->schedule->shift->start_time, 0, 5),
                        'end_time' => substr((string) $attendance->schedule->shift->end_time, 0, 5),
                    ] : null,
                    'location' => $attendance->schedule->workLocation?->only(['id', 'name']),
                ] : null,
                'punches' => $attendance->punches->map(fn (AttendancePunch $punch) => [
                    'id' => $punch->id,
                    'type' => $punch->type?->value,
                    'punched_at' => $punch->punched_at?->toIso8601String(),
                    'latitude' => $punch->latitude !== null ? (float) $punch->latitude : null,
                    'longitude' => $punch->longitude !== null ? (float) $punch->longitude : null,
                    'accuracy_m' => $punch->accuracy_m,
                    'distance_m' => $punch->distance_m,
                    'trust_level' => $punch->trust_level?->value,
                    'risk_flags' => $punch->risk_flags ?? [],
                    'status' => $punch->status,
                    'source' => $punch->source,
                    'selfie_url' => $canViewSelfie && $punch->selfie_path
                        ? URL::temporarySignedRoute('attendance.selfie', now()->addMinutes(10), ['attendance' => $attendance->id, 'punch' => $punch->id])
                        : null,
                ]),
                'adjustments' => $attendance->adjustments->map(fn ($adjustment) => [
                    'id' => $adjustment->id,
                    'field' => $adjustment->field,
                    'before_value' => $adjustment->before_value,
                    'after_value' => $adjustment->after_value,
                    'note' => $adjustment->note,
                ]),
                'corrections' => $corrections->map(fn ($correction) => [
                    'id' => $correction->id,
                    'type' => $correction->type?->value,
                    'status' => $correction->status?->value,
                    'reason' => $correction->reason,
                    'requested_in_at' => $correction->requested_in_at?->toIso8601String(),
                    'requested_out_at' => $correction->requested_out_at?->toIso8601String(),
                    'approver' => $correction->approver?->only(['id', 'name']),
                ]),
            ],
            'canReview' => $request->user()->can('attendance.review'),
            'canCorrect' => $request->user()->can('correction.request'),
        ]);
    }

    public function review(Request $request, AttendanceDay $attendance): RedirectResponse
    {
        $this->authorize('review', $attendance);
        $this->ensurePeriodUnlocked($attendance->work_date->toDateString());

        $data = $request->validate([
            'action' => ['required', 'in:verify,flag'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $before = [
            'trust_level' => $attendance->trust_level?->value,
            'reviewed_at' => $attendance->reviewed_at?->toIso8601String(),
        ];

        $attendance->update([
            'trust_level' => $data['action'] === 'verify' ? 'verified' : 'review',
            'reviewed_at' => now('UTC'),
            'reviewed_by' => $request->user()->id,
            'review_note' => $data['note'] ?? null,
        ]);

        AuditLog::record('attendance.reviewed', $attendance, $before, [
            'action' => $data['action'],
            'trust_level' => $attendance->trust_level?->value,
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', $data['action'] === 'verify' ? 'Hari absensi diverifikasi.' : 'Hari absensi ditandai untuk ditinjau ulang.');
    }

    public function recalculate(Request $request, AttendanceDay $attendance, RecalculateAttendanceDay $recalculator): RedirectResponse
    {
        $this->authorize('review', $attendance);
        $this->ensurePeriodUnlocked($attendance->work_date->toDateString());

        $day = $recalculator->execute($attendance->employee, $attendance->work_date->toDateString(), true);

        AuditLog::record('attendance.recalculated', $attendance, [], [
            'work_date' => $attendance->work_date->toDateString(),
            'status' => $day?->status?->value,
        ]);

        return back()->with('success', 'Absensi dihitung ulang dari punch dan koreksi yang disetujui.');
    }

    public function selfie(Request $request, AttendanceDay $attendance, AttendancePunch $punch): StreamedResponse
    {
        abort_unless($request->hasValidSignature(), 403);
        abort_unless($punch->attendance_day_id === $attendance->id || $punch->employee_id === $attendance->employee_id, 404);
        $this->authorize('viewSelfie', $attendance);

        abort_unless($punch->selfie_path && Storage::disk('local')->exists($punch->selfie_path), 404);

        return Storage::disk('local')->response($punch->selfie_path, null, [
            'Cache-Control' => 'private, max-age=60',
            'Content-Disposition' => 'inline',
        ]);
    }

    public function mine(Request $request): Response
    {
        $user = $request->user()->loadMissing('employee');
        abort_unless($user->can('attendance.view.self'), 403, 'Peran Anda tidak memiliki akses absensi mandiri.');
        abort_unless($user->employee, 403);

        $days = AttendanceDay::query()
            ->with('schedule.shift:id,name,start_time,end_time,color')
            ->where('employee_id', $user->employee->id)
            ->orderByDesc('work_date')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AttendanceDay $day) => $this->daySummary($day));

        return Inertia::render('attendance/mine', [
            'days' => $days,
            'employee' => $user->employee->only(['id', 'name', 'employee_code']),
        ]);
    }

    private function daySummary(AttendanceDay $day): array
    {
        return [
            'id' => $day->id,
            'work_date' => $day->work_date->toDateString(),
            'status' => $day->status?->value,
            'status_label' => $day->status?->label(),
            'status_tone' => $day->status?->tone(),
            'employee' => $day->relationLoaded('employee') && $day->employee ? [
                ...$day->employee->only(['id', 'name', 'employee_code']),
                'department' => $day->employee->relationLoaded('department') ? $day->employee->department?->only(['id', 'name']) : null,
            ] : null,
            'first_in_at' => $day->first_in_at?->toIso8601String(),
            'last_out_at' => $day->last_out_at?->toIso8601String(),
            'late_minutes' => $day->late_minutes,
            'early_leave_minutes' => $day->early_leave_minutes,
            'worked_minutes' => $day->worked_minutes,
            'overtime_minutes' => $day->overtime_minutes,
            'break_minutes' => $day->break_minutes,
            'trust_level' => $day->trust_level?->value,
            'flags' => $day->flags ?? [],
            'reviewed_at' => $day->reviewed_at?->toIso8601String(),
            'review_note' => $day->review_note,
            'is_exception' => $day->isException(),
            'shift' => $day->relationLoaded('schedule') && $day->schedule?->shift ? [
                ...$day->schedule->shift->only(['id', 'name', 'color']),
                'start_time' => substr((string) $day->schedule->shift->start_time, 0, 5),
                'end_time' => substr((string) $day->schedule->shift->end_time, 0, 5),
            ] : null,
            'punches_count' => $day->relationLoaded('punches') ? $day->punches->count() : null,
        ];
    }

    private function ensurePeriodUnlocked(string $date): void
    {
        if (PeriodLock::isDateLocked($date)) {
            throw ValidationException::withMessages([
                'attendance' => 'Periode absensi ini sudah dikunci dan tidak dapat diubah.',
            ]);
        }
    }

    private function summarize($days): array
    {
        $counts = [];
        foreach (AttendanceStatus::cases() as $status) {
            $counts[$status->value] = $days->where('status', $status)->count();
        }

        return [
            'total' => $days->count(),
            'counts' => $counts,
            'late_minutes' => (int) $days->sum('late_minutes'),
            'overtime_minutes' => (int) $days->sum('overtime_minutes'),
            'worked_minutes' => (int) $days->sum('worked_minutes'),
            'exceptions' => $days->filter(fn (AttendanceDay $day) => $day->isException())->count(),
            'unreviewed' => $days->whereNull('reviewed_at')->count(),
        ];
    }
}
