<?php

namespace App\Http\Controllers;

use App\Actions\Scheduling\DetectScheduleConflicts;
use App\Actions\Scheduling\PublishSchedule;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\PeriodLock;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\WorkLocation;
use App\Support\Access\DataScope;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Schedule::class);

        $user = $request->user();
        $month = $this->normalizeMonth((string) $request->query('month', CompanyTime::today()->format('Y-m')));
        $start = CarbonImmutable::parse($month.'-01', CompanyTime::timezone())->startOfMonth();
        $end = $start->endOfMonth();

        $filters = [
            'month' => $month,
            'department' => $request->query('department'),
            'employee' => $request->query('employee'),
            'shift' => $request->query('shift'),
            'status' => (string) $request->query('status', ''),
        ];

        // The month grid is paginated by employee. Loading every employee's
        // month at once made the calendar grow with headcount even though only
        // a screenful is visible. Filters still apply to the whole dataset for
        // the summary counters below.
        $scheduleFilters = function ($query) use ($filters, $start, $end) {
            return $query
                ->when($filters['shift'], fn ($q, $shift) => $q->where('shift_id', $shift))
                ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->whereDate('work_date', '>=', $start->toDateString())
                ->whereDate('work_date', '<=', $end->toDateString());
        };

        $employeeQuery = DataScope::employees($user)
            ->with('department:id,name')
            ->where('status', 'active')
            ->when($filters['department'], fn ($q, $department) => $q->where('department_id', $department))
            ->when($filters['employee'], fn ($q, $employee) => $q->whereKey($employee));

        // A shift or status filter should not leave rows of employees who have
        // no matching schedule in the visible range.
        if ($filters['shift'] || $filters['status'] !== '') {
            $employeeQuery->whereHas('schedules', $scheduleFilters);
        }

        $employees = $employeeQuery
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $employeeIds = $employees->pluck('id');

        $schedules = Schedule::query()
            ->with([
                'employee:id,name,employee_code,department_id,work_location_id',
                'employee.department:id,name',
                'shift:id,name,start_time,end_time,color,crosses_midnight',
                'workLocation:id,name',
            ])
            ->visibleEmployee($user)
            ->whereIn('employee_id', $employeeIds)
            ->tap($scheduleFilters)
            ->orderBy('work_date')
            ->get();

        $statsQuery = Schedule::query()
            ->visibleEmployee($user)
            ->when($filters['department'], fn ($q, $department) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $department)))
            ->when($filters['employee'], fn ($q, $employee) => $q->where('employee_id', $employee));
        $statusCounts = $scheduleFilters($statsQuery)
            ->toBase()
            ->select('status')
            ->selectRaw('count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = [
            'total' => (int) $statusCounts->sum(),
            'published' => (int) ($statusCounts['published'] ?? 0),
            'draft' => (int) ($statusCounts['draft'] ?? 0),
            'conflicts' => 0,
        ];

        $conflicts = [];
        if ($user->can('schedule.manage') && $schedules->isNotEmpty()) {
            // Compare consecutive shifts in one query per page instead of the
            // previous three queries for every visible schedule.
            $nearby = Schedule::query()
                ->with('shift')
                ->whereIn('employee_id', $employeeIds)
                ->whereDate('work_date', '>=', $start->subDays(7)->toDateString())
                ->whereDate('work_date', '<=', $end->addDays(7)->toDateString())
                ->orderBy('employee_id')
                ->orderBy('work_date')
                ->get()
                ->groupBy('employee_id');

            $visibleIds = $schedules->pluck('id')->flip();

            foreach ($nearby as $employeeSchedules) {
                $ordered = $employeeSchedules->values();
                for ($i = 1; $i < $ordered->count(); $i++) {
                    $previous = $ordered[$i - 1];
                    $current = $ordered[$i];
                    if (! $previous->shift || ! $current->shift) {
                        continue;
                    }

                    $rest = $previous->shift->endAt($previous->work_date->toDateString())
                        ->diffInMinutes($current->shift->startAt($current->work_date->toDateString()), false);

                    if ($rest >= 480) {
                        continue;
                    }

                    if (isset($visibleIds[$current->id])) {
                        $conflicts[] = [
                            'schedule_id' => $current->id,
                            'employee' => $current->employee?->name,
                            'work_date' => $current->work_date->toDateString(),
                            'message' => 'Istirahat antar shift kurang dari 8 jam ('.$rest.' menit).',
                        ];
                    }

                    if (isset($visibleIds[$previous->id])) {
                        $conflicts[] = [
                            'schedule_id' => $previous->id,
                            'employee' => $previous->employee?->name,
                            'work_date' => $previous->work_date->toDateString(),
                            'message' => 'Shift berikutnya dimulai kurang dari 8 jam setelah shift ini selesai.',
                        ];
                    }
                }
            }

            $stats['conflicts'] = count($conflicts);
        }

        $holidays = Holiday::query()
            ->where('company_id', Company::current()?->id)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->date->toDateString() => $holiday->name]);

        return Inertia::render('schedules/index', [
            'month' => $month,
            'days' => collect(range(0, $end->day - 1))->map(function (int $offset) use ($start, $holidays) {
                $date = $start->addDays($offset);
                $key = $date->toDateString();

                return [
                    'date' => $key,
                    'day' => $date->day,
                    'weekday' => $date->isoWeekday(),
                    'is_weekend' => $date->isWeekend(),
                    'is_weekly_off' => $date->isoWeekday() === 7,
                    'is_today' => $date->isSameDay(CompanyTime::today()),
                    'holiday' => $holidays[$key] ?? null,
                ];
            })->all(),
            'schedules' => $schedules->map(fn (Schedule $schedule) => [
                'id' => $schedule->id,
                'employee' => $schedule->employee?->only(['id', 'name', 'employee_code']),
                'department' => $schedule->employee?->department?->only(['id', 'name']),
                'work_date' => $schedule->work_date->toDateString(),
                'shift' => $schedule->shift ? [
                    ...$schedule->shift->only(['id', 'name', 'color', 'crosses_midnight']),
                    'start_time' => substr((string) $schedule->shift->start_time, 0, 5),
                    'end_time' => substr((string) $schedule->shift->end_time, 0, 5),
                ] : null,
                'location' => $schedule->workLocation?->only(['id', 'name']),
                'status' => $schedule->status,
                'published_at' => $schedule->published_at?->toIso8601String(),
                'conflicts' => collect($conflicts)->where('schedule_id', $schedule->id)->pluck('message')->values(),
            ]),
            'filters' => $filters,
            'stats' => $stats,
            'pagination' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
                'from' => $employees->firstItem(),
                'to' => $employees->lastItem(),
            ],
            'employeeRows' => $employees->getCollection()->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'name' => $employee->name,
                'employee_code' => $employee->employee_code,
                'department' => $employee->department?->only(['id', 'name']),
            ])->values(),
            'options' => [
                'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
                'employees' => Employee::query()
                    ->visibleTo($user)
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get(['id', 'name', 'employee_code']),
                'shifts' => Shift::query()->where('is_active', true)->orderBy('start_time')->get(['id', 'name', 'start_time', 'end_time', 'color']),
                'locations' => WorkLocation::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            ],
            'canManage' => $user->can('schedule.manage'),
            'canPublish' => $user->can('schedule.publish'),
            'currentLock' => PeriodLock::query()->where('status', 'locked')->orderByDesc('period')->value('period'),
        ]);
    }

    public function store(Request $request, DetectScheduleConflicts $conflicts): RedirectResponse
    {
        $this->authorize('create', Schedule::class);

        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:100'],
            'employee_ids.*' => ['integer', 'exists:employees,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:1,7'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'work_location_id' => ['nullable', 'integer', 'exists:work_locations,id'],
            'overwrite' => ['boolean'],
        ]);

        $start = CarbonImmutable::parse($data['start_date']);
        $end = CarbonImmutable::parse($data['end_date']);

        $visible = DataScope::employeeIds($request->user());
        if ($visible !== [] && array_diff(array_unique($data['employee_ids']), $visible) !== []) {
            throw ValidationException::withMessages([
                'employee_ids' => 'Anda hanya dapat menugaskan karyawan dalam cakupan tim Anda.',
            ]);
        }

        if ($start->diffInDays($end) > 92) {
            throw ValidationException::withMessages(['end_date' => 'Rentang penugasan maksimal 92 hari.']);
        }

        $lockedMonth = PeriodLock::lockedMonthInRange($data['start_date'], $data['end_date']);
        if ($lockedMonth !== null) {
            throw ValidationException::withMessages([
                'start_date' => "Periode {$lockedMonth} sudah dikunci. Buka kunci sebelum mengubah jadwal.",
            ]);
        }

        $weekdays = $data['weekdays'] ?? [];
        $overwrite = (bool) ($data['overwrite'] ?? false);
        $canPublish = $request->user()->can('schedule.publish');
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $warnings = [];

        DB::transaction(function () use ($data, $start, $end, $weekdays, $overwrite, $canPublish, $conflicts, &$created, &$updated, &$skipped, &$warnings) {
            for ($date = $start->copy(); $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
                if ($weekdays !== [] && ! in_array($date->isoWeekday(), array_map('intval', $weekdays), true)) {
                    continue;
                }

                foreach (array_unique($data['employee_ids']) as $employeeId) {
                    $existing = Schedule::query()
                        ->where('employee_id', $employeeId)
                        ->whereDate('work_date', $date->toDateString())
                        ->first();

                    if ($existing && ! $overwrite) {
                        $skipped++;

                        continue;
                    }

                    // A published schedule is a committed agreement with the
                    // employee. Overwriting it silently is equivalent to
                    // republishing, so it requires schedule.publish. Editing a
                    // published row must also never demote it back to draft.
                    if ($existing && $existing->status === 'published' && ! $canPublish) {
                        $skipped++;
                        $warnings[] = $date->toDateString().': jadwal sudah dipublikasikan dan tidak dapat ditimpa tanpa izin publikasi.';

                        continue;
                    }

                    $found = $conflicts->execute($employeeId, $date->toDateString(), $existing?->id);
                    if ($conflicts->hasBlocking($found)) {
                        $skipped++;

                        continue;
                    }
                    foreach ($found as $conflict) {
                        $warnings[] = $date->toDateString().': '.$conflict['message'];
                    }

                    if ($existing) {
                        // Publication metadata is intentionally left untouched:
                        // a shift change on a published row stays published.
                        $existing->update([
                            'shift_id' => $data['shift_id'],
                            'work_location_id' => $data['work_location_id'] ?? null,
                        ]);
                        $updated++;
                    } else {
                        Schedule::query()->create([
                            'company_id' => Company::current()?->id,
                            'employee_id' => $employeeId,
                            'shift_id' => $data['shift_id'],
                            'work_location_id' => $data['work_location_id'] ?? null,
                            'work_date' => $date->toDateString(),
                            'status' => 'draft',
                        ]);
                        $created++;
                    }
                }
            }
        });

        AuditLog::record('schedule.bulk_assigned', null, [], [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
        ]);

        $message = "{$created} jadwal dibuat, {$updated} diperbarui, {$skipped} dilewati.";
        if ($warnings !== []) {
            $message .= ' Peringatan: '.implode(' ', array_slice(array_unique($warnings), 0, 3));
        }

        return back()->with('success', $message);
    }

    public function update(Request $request, Schedule $schedule): RedirectResponse
    {
        $this->authorize('update', $schedule);

        if ($schedule->status === 'published' && ! $request->user()->can('schedule.publish')) {
            return back()->with('error', 'Jadwal sudah dipublikasikan. Hubungi HR untuk mengubahnya.');
        }

        if (PeriodLock::isDateLocked($schedule->work_date->toDateString())) {
            return back()->with('error', 'Periode jadwal ini sudah dikunci. Buka kunci sebelum mengubahnya.');
        }

        // Publication is a separate, audited action. Editing must never flip the
        // status, otherwise schedule.manage could bypass schedule.publish by
        // demoting a published row and republishing it.
        $data = $request->validate([
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'work_location_id' => ['nullable', 'integer', 'exists:work_locations,id'],
        ]);

        $before = $schedule->only(['shift_id', 'work_location_id', 'status']);
        $schedule->update([
            'shift_id' => $data['shift_id'],
            'work_location_id' => $data['work_location_id'] ?? null,
        ]);

        AuditLog::record('schedule.updated', $schedule, $before, $schedule->only(array_keys($before)));

        return back()->with('success', 'Jadwal diperbarui.');
    }

    public function destroy(Request $request, Schedule $schedule): RedirectResponse
    {
        $this->authorize('delete', $schedule);

        if ($schedule->status === 'published' && ! $request->user()->can('schedule.publish')) {
            return back()->with('error', 'Jadwal terpublikasi tidak dapat dihapus.');
        }

        if (PeriodLock::isDateLocked($schedule->work_date->toDateString())) {
            return back()->with('error', 'Periode jadwal ini sudah dikunci. Buka kunci sebelum menghapusnya.');
        }

        AuditLog::record('schedule.deleted', $schedule, $schedule->only(['employee_id', 'work_date', 'shift_id']), []);
        $schedule->delete();

        return back()->with('success', 'Jadwal dihapus.');
    }

    public function publish(Request $request, PublishSchedule $publisher): RedirectResponse
    {
        $this->authorize('publish', Schedule::class);

        $data = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        $lockedMonth = PeriodLock::lockedMonthInRange($data['from_date'], $data['to_date']);
        if ($lockedMonth !== null) {
            throw ValidationException::withMessages([
                'from_date' => "Periode {$lockedMonth} sudah dikunci. Buka kunci sebelum mempublikasikan jadwal.",
            ]);
        }

        $count = $publisher->execute(
            $data['from_date'],
            $data['to_date'],
            $request->user(),
            $data['department_id'] ?? null,
        );

        return back()->with('success', "{$count} jadwal dipublikasikan.");
    }

    public function conflicts(Request $request, DetectScheduleConflicts $conflicts): JsonResponse
    {
        $this->authorize('viewAny', Schedule::class);

        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'work_date' => ['required', 'date'],
            'schedule_id' => ['nullable', 'integer', 'exists:schedules,id'],
        ]);

        $employee = Employee::query()->findOrFail($data['employee_id']);
        abort_unless(DataScope::canSeeEmployee($request->user(), $employee), 403);

        return response()->json([
            'conflicts' => $conflicts->execute($data['employee_id'], $data['work_date'], $data['schedule_id'] ?? null),
        ]);
    }

    private function normalizeMonth(string $month): string
    {
        return preg_match('/^\d{4}-\d{2}$/', $month) ? $month : CompanyTime::today()->format('Y-m');
    }
}
