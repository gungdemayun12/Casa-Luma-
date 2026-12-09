<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\DetermineNextPunchType;
use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\DataConsent;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\Schedule;
use App\Models\Setting;
use App\Models\ShiftSwap;
use App\Support\Time\CompanyTime;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MobileController extends Controller
{
    public function home(Request $request, DetermineNextPunchType $nextPunchType): Response
    {
        $user = $request->user()->loadMissing('employee.department', 'employee.position', 'employee.workLocation');
        abort_unless($user->can('attendance.view.self'), 403, 'Peran Anda tidak memiliki akses absensi mandiri.');
        $employee = $user->employee;
        abort_unless($employee, 403, 'Akun ini tidak terhubung dengan data karyawan.');

        $today = CompanyTime::today();
        $schedule = Schedule::query()
            ->with(['shift', 'workLocation'])
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $today->toDateString())
            ->first();

        $day = AttendanceDay::query()
            ->with(['punches' => fn ($q) => $q->orderBy('punched_at')])
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $today->toDateString())
            ->first();

        $location = $schedule?->workLocation ?? $employee->workLocation;

        $version = (string) Setting::get('data_consent_version', '1.0');
        $consent = DataConsent::query()
            ->where('employee_id', $employee->id)
            ->where('type', 'attendance_privacy')
            ->where('version', $version)
            ->exists();

        $recent = AttendanceDay::query()
            ->with('schedule.shift:id,name,start_time,end_time,color')
            ->where('employee_id', $employee->id)
            ->orderByDesc('work_date')
            ->limit(7)
            ->get()
            ->map(fn (AttendanceDay $attendance) => [
                'id' => $attendance->id,
                'work_date' => $attendance->work_date->toDateString(),
                'status' => $attendance->status?->value,
                'status_label' => $attendance->status?->label(),
                'first_in_at' => $attendance->first_in_at?->toIso8601String(),
                'last_out_at' => $attendance->last_out_at?->toIso8601String(),
                'late_minutes' => $attendance->late_minutes,
                'worked_minutes' => $attendance->worked_minutes,
                'shift' => $attendance->schedule?->shift?->name,
            ]);

        $monthDays = AttendanceDay::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $today->startOfMonth()->toDateString())
            ->whereDate('work_date', '<=', $today->endOfMonth()->toDateString())
            ->get();

        $pending = [
            'leave' => LeaveRequest::query()->where('employee_id', $employee->id)->where('status', RequestStatus::Pending->value)->count(),
            'overtime' => OvertimeRequest::query()->where('employee_id', $employee->id)->where('status', RequestStatus::Pending->value)->count(),
            'correction' => AttendanceCorrection::query()->where('employee_id', $employee->id)->where('status', RequestStatus::Pending->value)->count(),
            'shift_swap' => ShiftSwap::query()
                ->where(fn ($q) => $q->where('requester_id', $employee->id)->orWhere('partner_id', $employee->id))
                ->whereIn('status', ['pending_partner', 'pending_approval'])
                ->count(),
        ];

        return Inertia::render('mobile/home', [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'employee_code' => $employee->employee_code,
                'department' => $employee->department?->name,
                'position' => $employee->position?->name,
            ],
            'today' => $today->toDateString(),
            'serverTime' => CompanyTime::now()->toIso8601String(),
            'schedule' => $schedule ? [
                'id' => $schedule->id,
                'status' => $schedule->status,
                'shift' => $schedule->shift ? [
                    ...$schedule->shift->only(['id', 'name', 'color', 'break_minutes', 'late_tolerance_minutes']),
                    'start_time' => substr((string) $schedule->shift->start_time, 0, 5),
                    'end_time' => substr((string) $schedule->shift->end_time, 0, 5),
                    'start_at' => $schedule->shift->startAt($today->toDateString())->toIso8601String(),
                    'end_at' => $schedule->shift->endAt($today->toDateString())->toIso8601String(),
                ] : null,
                'location' => $location ? [
                    'id' => $location->id,
                    'name' => $location->name,
                    'radius_m' => $location->radius_m,
                    'mode' => $location->mode,
                    'requires_qr' => $location->requiresQr(),
                    'requires_wifi' => $location->requiresWifi(),
                    'has_coordinates' => $location->hasCoordinates(),
                    'latitude' => $location->hasCoordinates() ? (float) $location->latitude : null,
                    'longitude' => $location->hasCoordinates() ? (float) $location->longitude : null,
                ] : null,
            ] : null,
            'day' => $day ? [
                'id' => $day->id,
                'status' => $day->status?->value,
                'status_label' => $day->status?->label(),
                'first_in_at' => $day->first_in_at?->toIso8601String(),
                'last_out_at' => $day->last_out_at?->toIso8601String(),
                'late_minutes' => $day->late_minutes,
                'worked_minutes' => $day->worked_minutes,
                'overtime_minutes' => $day->overtime_minutes,
                'trust_level' => $day->trust_level?->value,
                'flags' => $day->flags ?? [],
                'punches' => $day->punches->map(fn ($punch) => [
                    'id' => $punch->id,
                    'type' => $punch->type?->value,
                    'punched_at' => $punch->punched_at?->toIso8601String(),
                    'trust_level' => $punch->trust_level?->value,
                    'risk_flags' => $punch->risk_flags ?? [],
                ]),
            ] : null,
            'nextType' => $nextPunchType->execute($employee->id, $today->toDateString()),
            'consentRequired' => ! $consent,
            'consentVersion' => $version,
            'recent' => $recent,
            'summary' => [
                'present' => $monthDays->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late])->count(),
                'late' => $monthDays->where('status', AttendanceStatus::Late)->count(),
                'absent' => $monthDays->where('status', AttendanceStatus::Absent)->count(),
                'leave' => $monthDays->where('status', AttendanceStatus::OnLeave)->count(),
                'overtime_minutes' => (int) $monthDays->sum('overtime_minutes'),
            ],
            'pending' => $pending,
            'devices' => $employee->devices()->whereNull('revoked_at')->get(['id', 'name', 'platform', 'last_seen_at']),
            'limits' => [
                'max_offline_punches' => (int) Setting::get('max_offline_punches', 10),
                'offline_queue_ttl_hours' => (int) Setting::get('offline_queue_ttl_hours', 24),
                'max_devices' => (int) Setting::get('max_devices_per_employee', 2),
                'low_accuracy_threshold_m' => (int) Setting::get('low_accuracy_threshold_m', 100),
            ],
        ]);
    }

    public function history(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('attendance.view.self'), 403);
        $employee = $user->employee;
        abort_unless($employee, 403);

        $month = (string) $request->query('month', CompanyTime::today()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = CompanyTime::today()->format('Y-m');
        }

        $start = CompanyTime::parse($month.'-01')->startOfMonth();
        $end = $start->endOfMonth();

        $days = AttendanceDay::query()
            ->with(['schedule.shift:id,name,start_time,end_time,color', 'punches' => fn ($q) => $q->orderBy('punched_at')])
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->orderByDesc('work_date')
            ->get()
            ->map(fn (AttendanceDay $day) => [
                'id' => $day->id,
                'work_date' => $day->work_date->toDateString(),
                'status' => $day->status?->value,
                'status_label' => $day->status?->label(),
                'first_in_at' => $day->first_in_at?->toIso8601String(),
                'last_out_at' => $day->last_out_at?->toIso8601String(),
                'late_minutes' => $day->late_minutes,
                'worked_minutes' => $day->worked_minutes,
                'overtime_minutes' => $day->overtime_minutes,
                'trust_level' => $day->trust_level?->value,
                'flags' => $day->flags ?? [],
                'shift' => $day->schedule?->shift?->name,
                'punches' => $day->punches->map(fn ($punch) => [
                    'type' => $punch->type?->value,
                    'punched_at' => $punch->punched_at?->toIso8601String(),
                    'trust_level' => $punch->trust_level?->value,
                ]),
            ]);

        return Inertia::render('mobile/history', [
            'month' => $month,
            'days' => $days,
            'summary' => [
                'present' => $days->whereIn('status', ['present', 'late'])->count(),
                'late' => $days->where('status', 'late')->count(),
                'absent' => $days->where('status', 'absent')->count(),
                'leave' => $days->where('status', 'on_leave')->count(),
                'worked_minutes' => (int) $days->sum('worked_minutes'),
                'overtime_minutes' => (int) $days->sum('overtime_minutes'),
            ],
        ]);
    }

    public function requests(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('attendance.view.self'), 403);
        $employee = $user->employee;
        abort_unless($employee, 403);

        return Inertia::render('mobile/requests', [
            'leaveRequests' => LeaveRequest::query()
                ->with('leaveType:id,name,color')
                ->where('employee_id', $employee->id)
                ->orderByDesc('start_date')
                ->limit(20)
                ->get()
                ->map(fn (LeaveRequest $leave) => [
                    'id' => $leave->id,
                    'start_date' => $leave->start_date->toDateString(),
                    'end_date' => $leave->end_date->toDateString(),
                    'days' => $leave->days(),
                    'status' => $leave->status?->value,
                    'reason' => $leave->reason,
                    'leave_type' => $leave->leaveType?->only(['id', 'name', 'color']),
                    'rejection_note' => $leave->rejection_note,
                ]),
            'overtimeRequests' => OvertimeRequest::query()
                ->where('employee_id', $employee->id)
                ->orderByDesc('work_date')
                ->limit(20)
                ->get()
                ->map(fn (OvertimeRequest $overtime) => [
                    'id' => $overtime->id,
                    'work_date' => $overtime->work_date->toDateString(),
                    'planned_minutes' => $overtime->planned_minutes,
                    'approved_minutes' => $overtime->approved_minutes,
                    'day_type' => $overtime->day_type?->value,
                    'status' => $overtime->status?->value,
                    'reason' => $overtime->reason,
                    'rejection_note' => $overtime->rejection_note,
                ]),
            'corrections' => AttendanceCorrection::query()
                ->where('employee_id', $employee->id)
                ->orderByDesc('work_date')
                ->limit(20)
                ->get()
                ->map(fn (AttendanceCorrection $correction) => [
                    'id' => $correction->id,
                    'work_date' => $correction->work_date->toDateString(),
                    'type' => $correction->type?->value,
                    'type_label' => $correction->type?->label(),
                    'status' => $correction->status?->value,
                    'reason' => $correction->reason,
                    'rejection_note' => $correction->rejection_note,
                ]),
            'leaveTypes' => LeaveType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'requires_attachment', 'is_paid']),
            'correctionWindowDays' => (int) Setting::get('correction_window_days', 7),
        ]);
    }

    public function profile(Request $request): Response
    {
        $user = $request->user()->loadMissing('employee.department', 'employee.position', 'employee.workLocation');
        abort_unless($user->can('attendance.view.self'), 403, 'Peran Anda tidak memiliki akses absensi mandiri.');
        $employee = $user->employee;
        abort_unless($employee, 403);

        $version = (string) Setting::get('data_consent_version', '1.0');

        return Inertia::render('mobile/profile', [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'employee_code' => $employee->employee_code,
                'email' => $employee->email,
                'phone' => $employee->phone,
                'department' => $employee->department?->name,
                'position' => $employee->position?->name,
                'work_location' => $employee->workLocation?->name,
            ],
            'user' => $user->only(['id', 'name', 'email', 'email_verified_at', 'mfa_confirmed_at']),
            'devices' => $employee->devices()->orderByDesc('last_seen_at')->get(['id', 'name', 'platform', 'last_seen_at', 'revoked_at']),
            'consent' => [
                'required' => ! DataConsent::query()
                    ->where('employee_id', $employee->id)
                    ->where('type', 'attendance_privacy')
                    ->where('version', $version)
                    ->exists(),
                'version' => $version,
                'accepted_at' => DataConsent::query()
                    ->where('employee_id', $employee->id)
                    ->where('type', 'attendance_privacy')
                    ->where('version', $version)
                    ->value('accepted_at'),
            ],
            'maxDevices' => (int) Setting::get('max_devices_per_employee', 2),
        ]);
    }
}
