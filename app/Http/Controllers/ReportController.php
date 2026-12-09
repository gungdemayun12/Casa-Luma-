<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Schedule;
use App\Support\Access\DataScope;
use App\Support\Export\Csv;
use App\Support\Export\Excel;
use App\Support\Time\CompanyTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct()
    {
        //
    }

    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'report.view');

        $user = $request->user();
        $data = $this->buildReport($request);

        $periods = collect(range(0, 11))->map(function (int $offset) {
            $date = now('UTC')->startOfMonth()->subMonths($offset);

            return ['value' => $date->format('Y-m'), 'label' => $date->translatedFormat('F Y')];
        })->all();

        return Inertia::render('reports/index', [
            'month' => $data['month'],
            'range' => $data['range'],
            'employees' => $data['employees'],
            'totals' => $data['totals'],
            'trend' => $data['trend'],
            'departments' => $data['departments'],
            'attention' => $data['attention'],
            'filters' => $data['filters'],
            'departmentOptions' => Department::query()->orderBy('name')->get(['id', 'name']),
            'periods' => $periods,
            'canExport' => $user->can('report.export'),
        ]);
    }

    public function export(Request $request)
    {
        $this->authorizePermission($request, 'report.export');

        $data = $this->buildReport($request);
        $type = (string) $request->query('type', 'summary');
        $format = strtolower((string) $request->query('format', 'csv'));

        if ($type === 'detail') {
            $days = AttendanceDay::query()
                ->with(['employee:id,name,employee_code', 'employee.department:id,name', 'schedule.shift:id,name,start_time,end_time'])
                ->when($data['scope'] !== [], fn ($q) => $q->whereIn('employee_id', $data['scope']))
                ->when($data['filters']['department'], fn ($q, $departmentId) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $departmentId)))
                ->whereDate('work_date', '>=', $data['range']['from'])
                ->whereDate('work_date', '<=', $data['range']['to'])
                ->orderBy('work_date')
                ->orderBy('employee_id')
                ->get();

            $headers = ['Tanggal', 'Kode', 'Nama', 'Departemen', 'Status', 'Shift', 'Masuk', 'Pulang', 'Telat (menit)', 'Pulang cepat (menit)', 'Jam kerja (menit)', 'Lembur (menit)', 'Trust', 'Flag'];
            $rows = $days->map(fn (AttendanceDay $day) => [
                $day->work_date->toDateString(),
                $day->employee?->employee_code,
                $day->employee?->name,
                $day->employee?->department?->name,
                $day->status?->label(),
                $day->schedule?->shift?->name,
                $day->first_in_at?->setTimezone(CompanyTime::timezone())->format('H:i'),
                $day->last_out_at?->setTimezone(CompanyTime::timezone())->format('H:i'),
                $day->late_minutes,
                $day->early_leave_minutes,
                $day->worked_minutes,
                $day->overtime_minutes,
                $day->trust_level?->value,
                implode(',', $day->flags ?? []),
            ]);

            if ($format === 'excel') {
                return Excel::stream(
                    'Detail Kehadiran Harian',
                    'Periode '.$data['range']['from'].' s/d '.$data['range']['to'],
                    $headers,
                    $rows,
                    'laporan-absensi-'.$data['month'].'.xls',
                    ['string', 'string', 'string', 'string', 'string', 'string', 'string', 'string', 'number', 'number', 'number', 'number', 'string', 'string'],
                );
            }

            if ($format === 'pdf') {
                $pdf = Pdf::loadView('reports.attendance-pdf', [
                    'title' => 'Laporan Detail Kehadiran Harian',
                    'type' => 'detail',
                    'month' => $data['month'],
                    'range' => $data['range'],
                    'totals' => $data['totals'],
                    'rows' => $rows->all(),
                    'company' => Company::current(),
                    'printedAt' => CompanyTime::now()->format('d/m/Y H:i').' '.CompanyTime::timezone(),
                    'actor' => $request->user()?->name ?? 'Sistem',
                ])->setPaper('a4', 'landscape');

                return $pdf->download('laporan-absensi-'.$data['month'].'.pdf');
            }

            return Csv::stream(
                $headers,
                $rows,
                'laporan-absensi-'.$data['month'].'.csv',
            );
        }

        $headers = ['Kode', 'Nama', 'Departemen', 'Hari terjadwal', 'Hadir', 'Telat', 'Absen', 'Cuti', 'Telat (menit)', 'Jam kerja (jam)', 'Lembur (jam)', 'Cuti (hari)'];
        $rows = collect($data['employees'])->map(fn (array $row) => [
            $row['employee_code'],
            $row['name'],
            $row['department'],
            $row['scheduled'],
            $row['present'],
            $row['late'],
            $row['absent'],
            $row['leave'],
            $row['late_minutes'],
            round($row['worked_minutes'] / 60, 1),
            round($row['overtime_minutes'] / 60, 1),
            $row['leave_days'],
        ]);

        if ($format === 'excel') {
            return Excel::stream(
                'Rekapitulasi Kehadiran Karyawan',
                'Periode '.$data['range']['from'].' s/d '.$data['range']['to'],
                $headers,
                $rows,
                'rekap-absensi-'.$data['month'].'.xls',
                ['string', 'string', 'string', 'number', 'number', 'number', 'number', 'number', 'number', 'number', 'number', 'number'],
            );
        }

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('reports.attendance-pdf', [
                'title' => 'Rekapitulasi Kehadiran Karyawan',
                'type' => 'summary',
                'month' => $data['month'],
                'range' => $data['range'],
                'totals' => $data['totals'],
                'rows' => $rows->all(),
                'company' => Company::current(),
                'printedAt' => CompanyTime::now()->format('d/m/Y H:i').' '.CompanyTime::timezone(),
                'actor' => $request->user()?->name ?? 'Sistem',
            ])->setPaper('a4', 'landscape');

            return $pdf->download('rekap-absensi-'.$data['month'].'.pdf');
        }

        return Csv::stream(
            $headers,
            $rows,
            'rekap-absensi-'.$data['month'].'.csv',
        );
    }

    private function buildReport(Request $request): array
    {
        $user = $request->user();
        $month = (string) $request->query('month', CompanyTime::today()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = CompanyTime::today()->format('Y-m');
        }

        $start = CarbonImmutable::parse($month.'-01', CompanyTime::timezone())->startOfMonth();
        $end = $start->endOfMonth();
        if ($end->greaterThan(CompanyTime::today())) {
            $end = CompanyTime::today();
        }

        $filters = [
            'month' => $month,
            'department' => $request->query('department'),
        ];

        $scope = DataScope::employeeIds($user);
        $employees = Employee::query()
            ->with(['department:id,name', 'position:id,name'])
            ->visibleTo($user)
            ->where('status', 'active')
            ->when($filters['department'], fn ($q, $department) => $q->where('department_id', $department))
            ->orderBy('name')
            ->get();

        $employeeIds = $employees->pluck('id');

        $days = AttendanceDay::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->get();

        $schedules = Schedule::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->select('employee_id', DB::raw('count(*) as total'))
            ->groupBy('employee_id')
            ->get()
            ->pluck('total', 'employee_id');

        $overtime = OvertimeRequest::query()
            ->whereIn('employee_id', $employeeIds)
            ->where('status', RequestStatus::Approved->value)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->get()
            ->groupBy('employee_id');

        $leaves = LeaveRequest::query()
            ->whereIn('employee_id', $employeeIds)
            ->where('status', RequestStatus::Approved->value)
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->get()
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($days, $schedules, $overtime, $leaves, $start, $end) {
            $mine = $days->where('employee_id', $employee->id);
            $overtimeMinutes = (int) ($overtime->get($employee->id)?->sum('approved_minutes') ?? 0);
            $leaveDays = (int) ($leaves->get($employee->id)?->sum(function (LeaveRequest $leave) use ($start, $end) {
                $from = CarbonImmutable::parse($leave->start_date);
                $to = CarbonImmutable::parse($leave->end_date);
                if ($from->lessThan($start)) {
                    $from = $start->copy();
                }
                if ($to->greaterThan($end)) {
                    $to = $end->copy();
                }

                return $to->lessThan($from) ? 0 : (int) $from->diffInDays($to) + 1;
            }) ?? 0);

            return [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->name,
                'department' => $employee->department?->name,
                'department_id' => $employee->department_id,
                'position' => $employee->position?->name,
                'scheduled' => (int) ($schedules[$employee->id] ?? 0),
                'present' => $mine->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late])->count(),
                'late' => $mine->where('status', AttendanceStatus::Late)->count(),
                'absent' => $mine->where('status', AttendanceStatus::Absent)->count(),
                'leave' => $mine->where('status', AttendanceStatus::OnLeave)->count(),
                'leave_days' => $leaveDays,
                'late_minutes' => (int) $mine->sum('late_minutes'),
                'early_leave_minutes' => (int) $mine->sum('early_leave_minutes'),
                'worked_minutes' => (int) $mine->sum('worked_minutes'),
                'overtime_minutes' => $overtimeMinutes,
                'exceptions' => $mine->filter(fn (AttendanceDay $day) => $day->isException())->count(),
                'attendance_rate' => (int) ($schedules[$employee->id] ?? 0) > 0
                    ? round(($mine->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late])->count() / max(1, (int) $schedules[$employee->id])) * 100, 1)
                    : 0,
            ];
        })->values()->all();

        $totals = [
            'employees' => count($rows),
            'scheduled' => array_sum(array_column($rows, 'scheduled')),
            'present' => array_sum(array_column($rows, 'present')),
            'late' => array_sum(array_column($rows, 'late')),
            'absent' => array_sum(array_column($rows, 'absent')),
            'leave' => array_sum(array_column($rows, 'leave')),
            'late_minutes' => array_sum(array_column($rows, 'late_minutes')),
            'worked_minutes' => array_sum(array_column($rows, 'worked_minutes')),
            'overtime_minutes' => array_sum(array_column($rows, 'overtime_minutes')),
            'exceptions' => array_sum(array_column($rows, 'exceptions')),
        ];
        $totals['attendance_rate'] = $totals['scheduled'] > 0
            ? round(($totals['present'] / $totals['scheduled']) * 100, 1)
            : 0;

        $trendRows = $days->groupBy(fn (AttendanceDay $day) => $day->work_date->toDateString());
        $trend = [];
        for ($date = $start->copy(); $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $group = $trendRows->get($key, collect());
            $trend[] = [
                'date' => $key,
                'present' => $group->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late])->count(),
                'late' => $group->where('status', AttendanceStatus::Late)->count(),
                'absent' => $group->where('status', AttendanceStatus::Absent)->count(),
            ];
        }

        $departmentMap = [];
        foreach ($rows as $row) {
            $name = $row['department'] ?? 'Tanpa departemen';
            $departmentMap[$name] ??= [
                'name' => $name,
                'employees' => 0,
                'present' => 0,
                'late' => 0,
                'absent' => 0,
                'scheduled' => 0,
            ];
            $departmentMap[$name]['employees']++;
            $departmentMap[$name]['present'] += $row['present'];
            $departmentMap[$name]['late'] += $row['late'];
            $departmentMap[$name]['absent'] += $row['absent'];
            $departmentMap[$name]['scheduled'] += $row['scheduled'];
        }
        foreach ($departmentMap as &$department) {
            $department['attendance_rate'] = $department['scheduled'] > 0
                ? round(($department['present'] / $department['scheduled']) * 100, 1)
                : 0;
        }
        unset($department);

        $attention = collect($rows)
            ->sortByDesc(fn (array $row) => $row['late'] * 2 + $row['absent'] * 3 + $row['exceptions'])
            ->take(6)
            ->filter(fn (array $row) => $row['late'] + $row['absent'] + $row['exceptions'] > 0)
            ->values()
            ->all();

        return [
            'month' => $month,
            'range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'employees' => $rows,
            'totals' => $totals,
            'trend' => $trend,
            'departments' => array_values($departmentMap),
            'attention' => $attention,
            'filters' => $filters,
            'scope' => $scope,
        ];
    }

    private function authorizePermission(Request $request, string $permission): void
    {
        abort_unless($request->user()->can($permission), 403);
    }
}
