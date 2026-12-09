<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Shift::class);

        return Inertia::render('shifts/index', [
            'shifts' => Shift::query()
                ->where('company_id', Company::current()?->id)
                ->withCount('schedules')
                ->orderBy('start_time')
                ->get()
                ->map(fn (Shift $shift) => [
                    'id' => $shift->id,
                    'name' => $shift->name,
                    'start_time' => substr((string) $shift->start_time, 0, 5),
                    'end_time' => substr((string) $shift->end_time, 0, 5),
                    'crosses_midnight' => $shift->crosses_midnight,
                    'break_minutes' => $shift->break_minutes,
                    'late_tolerance_minutes' => $shift->late_tolerance_minutes,
                    'early_leave_tolerance_minutes' => $shift->early_leave_tolerance_minutes,
                    'overtime_tolerance_minutes' => $shift->overtime_tolerance_minutes,
                    'color' => $shift->color,
                    'is_active' => $shift->is_active,
                    'duration_minutes' => $shift->durationMinutes(),
                    'schedules_count' => $shift->schedules_count,
                ]),
            'canManage' => $request->user()->can('shift.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Shift::class);

        $data = $this->validated($request);
        $shift = Shift::query()->create(['company_id' => Company::current()?->id, ...$data]);

        AuditLog::record('shift.created', $shift, [], $shift->only(['name', 'start_time', 'end_time']));

        return back()->with('success', 'Shift ditambahkan.');
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        $this->authorize('update', $shift);

        $before = $shift->only(['name', 'start_time', 'end_time', 'break_minutes', 'color', 'is_active']);
        $shift->update($this->validated($request));

        AuditLog::record('shift.updated', $shift, $before, $shift->only(array_keys($before)));

        return back()->with('success', 'Shift diperbarui.');
    }

    public function destroy(Request $request, Shift $shift): RedirectResponse
    {
        $this->authorize('delete', $shift);

        if ($shift->schedules()->exists()) {
            $shift->update(['is_active' => false]);
            AuditLog::record('shift.deactivated', $shift, ['is_active' => true], ['is_active' => false]);

            return back()->with('success', 'Shift sudah dipakai jadwal, jadi dinonaktifkan.');
        }

        $shift->delete();
        AuditLog::record('shift.deleted', $shift, $shift->only(['name']), []);

        return back()->with('success', 'Shift dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'early_leave_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'overtime_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active' => ['boolean'],
        ]);

        $start = $data['start_time'];
        $end = $data['end_time'];

        return [
            'name' => $data['name'],
            'start_time' => $start.':00',
            'end_time' => $end.':00',
            'crosses_midnight' => Shift::detectCrossesMidnight($start, $end),
            'break_minutes' => $data['break_minutes'],
            'late_tolerance_minutes' => $data['late_tolerance_minutes'],
            'early_leave_tolerance_minutes' => $data['early_leave_tolerance_minutes'],
            'overtime_tolerance_minutes' => $data['overtime_tolerance_minutes'],
            'color' => $data['color'],
            'is_active' => $data['is_active'] ?? true,
        ];
    }
}
