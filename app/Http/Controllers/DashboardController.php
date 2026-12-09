<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\DetermineNextPunchType;
use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LocationProofToken;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\PeriodLock;
use App\Models\Schedule;
use App\Models\ShiftSwap;
use App\Models\WorkLocation;
use App\Support\Access\DataScope;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DetermineNextPunchType $nextPunchType): Response
    {
        $user = $request->user();

        abort_unless($user->can('dashboard.view'), 403);

        $user->loadMissing('employee.department', 'employee.position', 'employee.workLocation');
        $employee = $user->employee;

        $viewer = match (true) {
            $user->hasRole('super_admin') => 'super_admin',
            $user->hasRole('hr_admin') => 'hr',
            $user->hasRole('manager') => 'manager',
            $user->hasRole('auditor') => 'auditor',
            default => 'employee',
        };

        // Only a viewer with an employee profile can use the personal dashboard
        // sections; without one they would be shown a broken self-service view.
        if ($viewer === 'employee' && $employee === null) {
            $viewer = 'auditor';
        }

        $today = CompanyTime::today();
        $period = $today->format('Y-m');
        $scope = DataScope::employeeIds($user);
        $scoped = fn ($query) => $scope === [] ? $query : $query->whereIn('employee_id', $scope);

        $days = $scoped(AttendanceDay::query())
            ->whereDate('work_date', $today->toDateString())
            ->get();

        $counts = [
            'present' => $days->where('status', AttendanceStatus::Present)->count(),
            'late' => $days->where('status', AttendanceStatus::Late)->count(),
            'absent' => $days->where('status', AttendanceStatus::Absent)->count(),
            'on_leave' => $days->where('status', AttendanceStatus::OnLeave)->count(),
            'day_off' => $days->whereIn('status', [AttendanceStatus::DayOff, AttendanceStatus::Holiday])->count(),
            'off_schedule' => $days->where('status', AttendanceStatus::OffSchedule)->count(),
        ];

        $scheduledTodayQuery = $scoped(Schedule::query())
            ->whereDate('work_date', $today->toDateString())
            ->where('status', 'published');
        $scheduledToday = (clone $scheduledTodayQuery)->count();
        $notYetToday = (clone $scheduledTodayQuery)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('attendance_days')
                    ->whereColumn('attendance_days.employee_id', 'schedules.employee_id')
                    ->whereColumn('attendance_days.work_date', 'schedules.work_date');
            })
            ->count();
        $headcount = $scope === []
            ? Employee::query()->where('status', 'active')->count()
            : Employee::query()->whereIn('id', $scope)->where('status', 'active')->count();

        $trendDays = match ($viewer) {
            'manager' => 7,
            'hr', 'auditor' => 30,
            default => 14,
        };
        $trend = $this->trend($scope, $trendDays);
        $pending = $this->pending($scope);
        $exceptions = $this->exceptions($scope);
        $shiftCoverage = [];
        $periodReadiness = null;
        $locationStatus = null;
        $payrollReadiness = null;
        $systemHealth = null;

        $employeeToday = null;
        $monthSummary = null;
        $weekSummary = null;
        $latestPayslip = null;
        $upcoming = [];
        $punchState = null;

        if ($employee) {
            $schedule = Schedule::query()
                ->with('shift', 'workLocation')
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $today->toDateString())
                ->where('status', 'published')
                ->first();

            $day = AttendanceDay::query()
                ->with(['punches' => fn ($q) => $q->orderBy('punched_at')])
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $today->toDateString())
                ->first();

            $employeeToday = [
                'schedule' => $schedule ? [
                    'id' => $schedule->id,
                    'shift' => $schedule->shift?->only(['id', 'name', 'start_time', 'end_time', 'color', 'break_minutes']),
                    'location' => $schedule->workLocation?->only(['id', 'name', 'mode', 'radius_m']),
                    'status' => $schedule->status,
                ] : null,
                'day' => $day ? $this->dayPayload($day) : null,
            ];

            $monthDays = AttendanceDay::query()
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', '>=', $today->startOfMonth()->toDateString())
                ->whereDate('work_date', '<=', $today->toDateString())
                ->get();

            $monthSummary = [
                'period' => $today->format('Y-m'),
                'present' => $monthDays->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late])->count(),
                'late' => $monthDays->where('status', AttendanceStatus::Late)->count(),
                'absent' => $monthDays->where('status', AttendanceStatus::Absent)->count(),
                'leave' => $monthDays->where('status', AttendanceStatus::OnLeave)->count(),
                'overtime_minutes' => (int) $monthDays->sum('overtime_minutes'),
                'worked_minutes' => (int) $monthDays->sum('worked_minutes'),
            ];

            $weekStart = $today->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
            $weekDays = AttendanceDay::query()
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', '>=', $weekStart)
                ->whereDate('work_date', '<=', $today->toDateString())
                ->get();
            $weekSummary = [
                'from' => $weekStart,
                'to' => $today->toDateString(),
                'present' => $weekDays->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late])->count(),
                'late' => $weekDays->where('status', AttendanceStatus::Late)->count(),
                'leave' => $weekDays->where('status', AttendanceStatus::OnLeave)->count(),
                'overtime_minutes' => (int) $weekDays->sum('overtime_minutes'),
            ];

            $upcoming = Schedule::query()
                ->with('shift:id,name,start_time,end_time,color', 'workLocation:id,name')
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', '>=', $today->toDateString())
                ->whereDate('work_date', '<=', $today->addDays(7)->toDateString())
                ->where('status', 'published')
                ->orderBy('work_date')
                ->get()
                ->map(fn (Schedule $item) => [
                    'id' => $item->id,
                    'work_date' => $item->work_date->toDateString(),
                    'status' => $item->status,
                    'shift' => $item->shift?->only(['id', 'name', 'start_time', 'end_time', 'color']),
                    'location' => $item->workLocation?->only(['id', 'name']),
                ])
                ->all();

            $approvedRun = PayrollRun::query()
                ->where('company_id', $user->company_id)
                ->where('status', 'approved')
                ->whereHas('items', fn ($query) => $query->where('employee_id', $employee->id))
                ->orderByDesc('period')
                ->orderByDesc('revision')
                ->first();
            $latestPayslip = $approvedRun ? [
                'period' => $approvedRun->period,
                'url' => route('payroll.payslip', [$approvedRun->id, $employee->id]),
            ] : null;

            $lastPunch = $day?->punches?->sortByDesc('punched_at')->first();
            $nextType = $nextPunchType->execute($employee->id, $today->toDateString());
            $punchState = [
                'can_punch' => $schedule !== null && $schedule->status === 'published' && $user->can('attendance.view.self') && $nextType !== null,
                'next_type' => $nextType,
                'last_punch' => $lastPunch ? [
                    'type' => $lastPunch->type?->value,
                    'punched_at' => $lastPunch->punched_at?->toIso8601String(),
                    'trust_level' => $lastPunch->trust_level?->value,
                ] : null,
                'device_count' => $employee->devices()->whereNull('revoked_at')->count(),
            ];
        }

        if ($viewer === 'manager') {
            $coverageSchedules = Schedule::query()
                ->with('shift:id,name')
                ->whereDate('work_date', $today->toDateString())
                ->where('status', 'published')
                ->whereIn('employee_id', $scope)
                ->get();
            $attendingIds = AttendanceDay::query()
                ->whereDate('work_date', $today->toDateString())
                ->whereIn('employee_id', $scope)
                ->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late])
                ->pluck('employee_id')
                ->all();
            $shiftCoverage = $coverageSchedules
                ->groupBy('shift_id')
                ->map(function ($items) use ($attendingIds) {
                    $scheduled = $items->count();
                    $attending = $items->filter(fn (Schedule $schedule) => in_array($schedule->employee_id, $attendingIds, true))->count();

                    return [
                        'shift_id' => $items->first()->shift_id,
                        'shift' => $items->first()->shift?->name ?? 'Shift tidak tersedia',
                        'scheduled' => $scheduled,
                        'attending' => $attending,
                        'gap' => $scheduled - $attending,
                    ];
                })
                ->values()
                ->all();
        }

        if ($viewer === 'hr') {
            $periodStart = $today->startOfMonth()->toDateString();
            $periodEnd = $today->toDateString();
            $periodReadiness = [
                'incomplete_punches' => AttendanceDay::query()
                    ->whereIn('employee_id', $scope)
                    ->whereDate('work_date', '>=', $periodStart)
                    ->whereDate('work_date', '<=', $periodEnd)
                    ->whereJsonContains('flags', 'missing_out')
                    ->count(),
                'pending_corrections' => AttendanceCorrection::query()
                    ->whereIn('employee_id', $scope)
                    ->where('status', RequestStatus::Pending->value)
                    ->count(),
                'pending_leaves' => LeaveRequest::query()
                    ->whereIn('employee_id', $scope)
                    ->where('status', RequestStatus::Pending->value)
                    ->count(),
                'locked' => PeriodLock::query()
                    ->where('company_id', $user->company_id)
                    ->where('period', $period)
                    ->where('status', 'locked')
                    ->exists(),
            ];
            $locationStatus = [
                'active' => WorkLocation::query()
                    ->where('company_id', $user->company_id)
                    ->where('is_active', true)
                    ->count(),
                'without_coordinates' => WorkLocation::query()
                    ->where('company_id', $user->company_id)
                    ->where('is_active', true)
                    ->where(fn ($query) => $query->whereNull('latitude')->orWhereNull('longitude'))
                    ->count(),
                'expired_qr_tokens' => LocationProofToken::query()
                    ->whereHas('workLocation', fn ($query) => $query->where('company_id', $user->company_id))
                    ->whereNull('used_at')
                    ->where('expires_at', '<', now('UTC'))
                    ->count(),
            ];
            $payrollReadiness = [
                'pending_runs' => PayrollRun::query()
                    ->where('company_id', $user->company_id)
                    ->where('period', $period)
                    ->where('status', 'pending')
                    ->count(),
            ];
        }

        if ($viewer === 'super_admin') {
            $deviceQuery = Device::query()->whereIn('employee_id', $scope);
            $employeesWithManyDevices = DB::table('devices')
                ->whereIn('employee_id', $scope)
                ->whereNull('revoked_at')
                ->select('employee_id')
                ->groupBy('employee_id')
                ->havingRaw('COUNT(*) >= ?', [3])
                ->get()
                ->count();

            $systemHealth = [
                'queue_driver' => config('queue.default'),
                'pending_jobs' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : null,
                'failed_jobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
                'device_anomalies' => [
                    'revoked_last_24h' => (clone $deviceQuery)
                        ->whereNotNull('revoked_at')
                        ->where('revoked_at', '>=', now('UTC')->subDay())
                        ->count(),
                    'employees_with_three_or_more_active_devices' => $employeesWithManyDevices,
                ],
                'recent_audit' => AuditLog::query()
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get(['action', 'created_at'])
                    ->map(fn (AuditLog $log) => [
                        'action' => $log->action,
                        'at' => $log->created_at?->toIso8601String(),
                        'actor' => null,
                    ])
                    ->all(),
            ];
        }

        $currentLock = PeriodLock::query()
            ->where('company_id', $user->company_id)
            ->where('status', 'locked')
            ->orderByDesc('period')
            ->value('period');

        $departments = in_array($viewer, ['hr', 'admin', 'super_admin', 'auditor'], true)
            ? Department::query()
                ->where('company_id', $user->company_id)
                ->withCount(['employees' => fn ($q) => $q->where('status', 'active')])
                ->orderBy('name')
                ->get()
                ->map(fn (Department $department) => [
                    'id' => $department->id,
                    'name' => $department->name,
                    'code' => $department->code,
                    'employees_count' => $department->employees_count,
                ])
                ->all()
            : [];

        if ($viewer === 'auditor') {
            $trendDays = 30;
        }

        return Inertia::render('dashboard', [
            'viewer' => $viewer,
            'today' => $today->toDateString(),
            'companyTime' => CompanyTime::now()->toIso8601String(),
            'trendDays' => $trendDays,
            'shiftCoverage' => $shiftCoverage,
            'periodReadiness' => $periodReadiness,
            'locationStatus' => $locationStatus,
            'payrollReadiness' => $payrollReadiness,
            'systemHealth' => $systemHealth,
            'stats' => [
                ...$counts,
                'scheduled' => $scheduledToday,
                'not_yet' => $notYetToday,
                'headcount' => $headcount,
                'pending_total' => array_sum(array_column($pending, 'count')),
            ],
            'trend' => $trend,
            'pending' => $pending,
            'exceptions' => $exceptions,
            'employeeToday' => $employeeToday,
            'monthSummary' => $monthSummary,
            'weekSummary' => $weekSummary,
            'latestPayslip' => $latestPayslip,
            'upcoming' => $upcoming,
            'punchState' => $punchState,
            'departments' => $departments,
            'currentLock' => $currentLock,
        ]);
    }

    /**
     * @param  array<int, int>  $scope
     * @return array<int, array{date: string, present: int, late: int, absent: int}>
     */
    private function trend(array $scope, int $days): array
    {
        $today = CompanyTime::today();
        $start = $today->subDays($days - 1);

        $rows = AttendanceDay::query()
            ->select('work_date', 'status', DB::raw('count(*) as total'))
            ->when($scope !== [], fn ($q) => $q->whereIn('employee_id', $scope))
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $today->toDateString())
            ->groupBy('work_date', 'status')
            ->get();

        $byDate = [];
        foreach ($rows as $row) {
            $date = CarbonImmutable::parse($row->work_date)->toDateString();
            $byDate[$date] ??= ['date' => $date, 'present' => 0, 'late' => 0, 'absent' => 0];
            $status = $row->status instanceof AttendanceStatus ? $row->status : AttendanceStatus::from($row->status);
            if ($status === AttendanceStatus::Present) {
                $byDate[$date]['present'] = (int) $row->total;
            } elseif ($status === AttendanceStatus::Late) {
                $byDate[$date]['late'] = (int) $row->total;
            } elseif ($status === AttendanceStatus::Absent) {
                $byDate[$date]['absent'] = (int) $row->total;
            }
        }

        $result = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->addDays($i)->toDateString();
            $result[] = $byDate[$date] ?? ['date' => $date, 'present' => 0, 'late' => 0, 'absent' => 0];
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $scope
     * @return array<int, array{key: string, label: string, count: int, url: string}>
     */
    private function pending(array $scope): array
    {
        $apply = fn ($query, string $column = 'employee_id') => $scope === [] ? $query : $query->whereIn($column, $scope);

        return [
            [
                'key' => 'correction',
                'label' => 'Koreksi absensi',
                'count' => $apply(AttendanceCorrection::query())->where('status', RequestStatus::Pending->value)->count(),
                'url' => '/corrections',
            ],
            [
                'key' => 'leave',
                'label' => 'Pengajuan cuti',
                'count' => $apply(LeaveRequest::query())->where('status', RequestStatus::Pending->value)->count(),
                'url' => '/leave',
            ],
            [
                'key' => 'overtime',
                'label' => 'Pengajuan lembur',
                'count' => $apply(OvertimeRequest::query())->where('status', RequestStatus::Pending->value)->count(),
                'url' => '/overtime',
            ],
            [
                'key' => 'shift_swap',
                'label' => 'Tukar shift',
                'count' => $apply(ShiftSwap::query(), 'requester_id')->whereIn('status', ['pending_partner', 'pending_approval'])->count(),
                'url' => '/shift-swaps',
            ],
        ];
    }

    /**
     * @param  array<int, int>  $scope
     * @return array<int, array<string, mixed>>
     */
    private function exceptions(array $scope): array
    {
        return AttendanceDay::query()
            ->with('employee:id,name,employee_code,department_id')
            ->when($scope !== [], fn ($q) => $q->whereIn('employee_id', $scope))
            ->where(function ($query) {
                $query->whereIn('trust_level', ['review', 'blocked'])
                    ->orWhere('status', AttendanceStatus::Absent->value)
                    ->orWhereJsonContains('flags', 'missing_out')
                    ->orWhereJsonContains('flags', 'outside_geofence');
            })
            ->whereNull('reviewed_at')
            ->whereDate('work_date', '>=', CompanyTime::today()->subDays(6)->toDateString())
            ->whereDate('work_date', '<=', CompanyTime::today()->toDateString())
            ->orderByDesc('work_date')
            ->limit(8)
            ->get()
            ->map(fn (AttendanceDay $day) => [
                'id' => $day->id,
                'work_date' => $day->work_date->toDateString(),
                'employee' => $day->employee?->only(['id', 'name', 'employee_code']),
                'status' => $day->status?->value,
                'trust_level' => $day->trust_level?->value,
                'flags' => $day->flags ?? [],
            ])
            ->all();
    }

    private function dayPayload(AttendanceDay $day): array
    {
        return [
            'id' => $day->id,
            'status' => $day->status?->value,
            'first_in_at' => $day->first_in_at?->toIso8601String(),
            'last_out_at' => $day->last_out_at?->toIso8601String(),
            'late_minutes' => $day->late_minutes,
            'early_leave_minutes' => $day->early_leave_minutes,
            'worked_minutes' => $day->worked_minutes,
            'overtime_minutes' => $day->overtime_minutes,
            'trust_level' => $day->trust_level?->value,
            'flags' => $day->flags ?? [],
            'punches' => $day->punches->map(fn ($punch) => [
                'id' => $punch->id,
                'type' => $punch->type?->value,
                'punched_at' => $punch->punched_at?->toIso8601String(),
                'trust_level' => $punch->trust_level?->value,
            ])->all(),
        ];
    }
}
