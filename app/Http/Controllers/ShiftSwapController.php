<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Actions\Scheduling\DetectScheduleConflicts;
use App\Models\AuditLog;
use App\Models\PeriodLock;
use App\Models\Schedule;
use App\Models\ShiftSwap;
use App\Support\Access\DataScope;
use App\Support\Notify\WorkflowNotifier;
use App\Support\Time\CompanyTime;
use App\Support\Workflow\StatusTransition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShiftSwapController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ShiftSwap::class);

        $user = $request->user();
        $employee = $user->employee;
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));

        $swaps = ShiftSwap::query()
            ->with([
                'requester:id,name,employee_code,company_id,manager_id,department_id',
                'partner:id,name,employee_code,company_id,manager_id,department_id',
                'requesterSchedule.shift:id,name,start_time,end_time,color',
                'partnerSchedule.shift:id,name,start_time,end_time,color',
                'approver:id,name',
            ])
            ->when(DataScope::employeeIds($user) !== [], function ($q) use ($user) {
                $ids = DataScope::employeeIds($user);
                $q->where(fn ($inner) => $inner->whereIn('requester_id', $ids)->orWhereIn('partner_id', $ids));
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $term = '%'.$search.'%';
                $q->where(function ($inner) use ($term) {
                    $inner->whereHas('requester', fn ($e) => $e->where('name', 'like', $term)->orWhere('employee_code', 'like', $term))
                        ->orWhereHas('partner', fn ($e) => $e->where('name', 'like', $term)->orWhere('employee_code', 'like', $term));
                });
            })
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ShiftSwap $swap) => [
                'id' => $swap->id,
                'status' => $swap->status,
                'reason' => $swap->reason,
                'requester' => $swap->requester?->only(['id', 'name', 'employee_code']),
                'partner' => $swap->partner?->only(['id', 'name', 'employee_code']),
                'requester_schedule' => $swap->requesterSchedule ? [
                    'id' => $swap->requesterSchedule->id,
                    'work_date' => $swap->requesterSchedule->work_date->toDateString(),
                    'shift' => $swap->requesterSchedule->shift?->only(['id', 'name', 'color']),
                    'start_time' => substr((string) $swap->requesterSchedule->shift?->start_time, 0, 5),
                    'end_time' => substr((string) $swap->requesterSchedule->shift?->end_time, 0, 5),
                ] : null,
                'partner_schedule' => $swap->partnerSchedule ? [
                    'id' => $swap->partnerSchedule->id,
                    'work_date' => $swap->partnerSchedule->work_date->toDateString(),
                    'shift' => $swap->partnerSchedule->shift?->only(['id', 'name', 'color']),
                    'start_time' => substr((string) $swap->partnerSchedule->shift?->start_time, 0, 5),
                    'end_time' => substr((string) $swap->partnerSchedule->shift?->end_time, 0, 5),
                ] : null,
                'partner_accepted_at' => $swap->partner_accepted_at?->toIso8601String(),
                'approver' => $swap->approver?->only(['id', 'name']),
                'approved_at' => $swap->approved_at?->toIso8601String(),
                'rejection_note' => $swap->rejection_note,
                'can_accept' => $user->can('acceptAsPartner', $swap),
                'can_approve' => $user->can('approve', $swap) && $swap->status === 'pending_approval',
                'can_reject' => $user->can('reject', $swap) && in_array($swap->status, ['pending_partner', 'pending_approval'], true),
                'can_cancel' => $user->can('cancel', $swap),
            ]);

        $mySchedules = [];
        $availableSchedules = [];
        $myDraftCount = 0;
        $draftPartnersByDate = [];

        if ($employee) {
            $start = CompanyTime::today();
            $end = $start->addDays(14);
            $from = $start->toDateString();
            $to = $end->toDateString();

            // Only published schedules can actually be swapped. Listing a draft
            // row made it look selectable even though the server always rejected
            // the request and the partner query (published only) stayed empty.
            $mySchedules = Schedule::query()
                ->with('shift:id,name,start_time,end_time,color')
                ->where('employee_id', $employee->id)
                ->where('status', 'published')
                ->whereDate('work_date', '>=', $from)
                ->whereDate('work_date', '<=', $to)
                ->orderBy('work_date')
                ->get()
                ->map(fn (Schedule $schedule) => [
                    'id' => $schedule->id,
                    'work_date' => $schedule->work_date->toDateString(),
                    'shift' => $schedule->shift?->only(['id', 'name', 'color']),
                    'start_time' => substr((string) $schedule->shift?->start_time, 0, 5),
                    'end_time' => substr((string) $schedule->shift?->end_time, 0, 5),
                ]);

            $myDraftCount = Schedule::query()
                ->where('employee_id', $employee->id)
                ->where('status', 'draft')
                ->whereDate('work_date', '>=', $from)
                ->whereDate('work_date', '<=', $to)
                ->count();

            $availableSchedules = Schedule::query()
                ->with(['employee:id,name,employee_code,company_id,department_id', 'shift:id,name,start_time,end_time,color'])
                ->where('employee_id', '!=', $employee->id)
                ->where('company_id', $employee->company_id)
                ->where('status', 'published')
                ->whereDate('work_date', '>=', $from)
                ->whereDate('work_date', '<=', $to)
                ->whereHas('employee', function ($q) use ($employee) {
                    $q->where('status', 'active')
                        ->where('company_id', $employee->company_id);
                    if ($employee->department_id !== null) {
                        $q->where('department_id', $employee->department_id);
                    }
                })
                ->orderBy('work_date')
                ->limit(600)
                ->get()
                ->map(fn (Schedule $schedule) => [
                    'id' => $schedule->id,
                    'employee' => $schedule->employee?->only(['id', 'name', 'employee_code']),
                    'work_date' => $schedule->work_date->toDateString(),
                    'shift' => $schedule->shift?->only(['id', 'name', 'color']),
                    'start_time' => substr((string) $schedule->shift?->start_time, 0, 5),
                    'end_time' => substr((string) $schedule->shift?->end_time, 0, 5),
                ]);

            // The admin calendar shows drafts and published rows side by side.
            // Count draft partner rows per date so the dialog can explain why a
            // date that looks full in the calendar has no swappable partner yet.
            $draftPartnersByDate = Schedule::query()
                ->where('employee_id', '!=', $employee->id)
                ->where('company_id', $employee->company_id)
                ->where('status', 'draft')
                ->whereDate('work_date', '>=', $from)
                ->whereDate('work_date', '<=', $to)
                ->whereHas('employee', function ($q) use ($employee) {
                    $q->where('status', 'active')
                        ->where('company_id', $employee->company_id);
                    if ($employee->department_id !== null) {
                        $q->where('department_id', $employee->department_id);
                    }
                })
                ->get(['work_date'])
                ->groupBy(fn (Schedule $schedule) => $schedule->work_date->toDateString())
                ->map(fn ($group) => $group->count())
                ->all();
        }

        return Inertia::render('shift-swaps/index', [
            'swaps' => $swaps,
            'filter' => ['status' => $status, 'search' => $search],
            'statuses' => ['pending_partner', 'pending_approval', 'approved', 'rejected', 'cancelled'],
            'canRequest' => $user->can('shift_swap.request') && $employee !== null,
            'mySchedules' => $mySchedules,
            'myDraftCount' => $myDraftCount,
            'draftPartnersByDate' => $draftPartnersByDate,
            'availableSchedules' => $availableSchedules,
        ]);
    }

    public function store(Request $request, WorkflowNotifier $notifier): RedirectResponse
    {
        $this->authorize('create', ShiftSwap::class);

        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Akun ini tidak terhubung dengan data karyawan.');

        $data = $request->validate([
            'requester_schedule_id' => ['required', 'integer', 'exists:schedules,id'],
            'partner_schedule_id' => ['required', 'integer', 'exists:schedules,id'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $mine = Schedule::query()->with('shift')->findOrFail($data['requester_schedule_id']);
        $theirs = Schedule::query()->with(['shift', 'employee'])->findOrFail($data['partner_schedule_id']);

        if ($mine->employee_id !== $employee->id) {
            return back()->withErrors(['requester_schedule_id' => 'Jadwal yang dipilih bukan milik Anda.'])->withInput();
        }
        if ($theirs->employee_id === $employee->id) {
            return back()->withErrors(['partner_schedule_id' => 'Pilih jadwal rekan kerja, bukan jadwal sendiri.'])->withInput();
        }

        // A swap exchanges two schedules, so both sides must belong to the same
        // company as the requester. Checking only the partner's department let
        // cross-company pairs through whenever a department was missing.
        if (
            $theirs->employee === null
            || (int) $mine->company_id !== (int) $employee->company_id
            || (int) $theirs->company_id !== (int) $employee->company_id
            || (int) $theirs->employee->company_id !== (int) $employee->company_id
        ) {
            return back()->withErrors(['partner_schedule_id' => 'Tukar shift hanya dapat dilakukan dengan rekan di perusahaan yang sama.'])->withInput();
        }

        if ($theirs->status !== 'published' || $mine->status !== 'published') {
            return back()->withErrors(['partner_schedule_id' => 'Tukar shift hanya untuk jadwal yang sudah dipublikasikan pada kedua sisi.'])->withInput();
        }

        if (
            $employee->department_id !== null
            && $theirs->employee->department_id !== null
            && (int) $employee->department_id !== (int) $theirs->employee->department_id
        ) {
            return back()->withErrors(['partner_schedule_id' => 'Tukar shift hanya dapat dilakukan dengan rekan di departemen yang sama.'])->withInput();
        }
        // Departemen kosong di salah satu sisi juga menutup kemungkinan swap,
        // karena batas departemen tidak dapat dipastikan.
        if ($employee->department_id === null || $theirs->employee->department_id === null) {
            return back()->withErrors(['partner_schedule_id' => 'Kedua karyawan harus memiliki departemen sebelum dapat bertukar shift.'])->withInput();
        }
        if (! $mine->work_date->isSameDay($theirs->work_date)) {
            return back()->withErrors(['partner_schedule_id' => 'Tukar shift hanya untuk tanggal yang sama.'])->withInput();
        }
        if ($mine->work_date->isPast()) {
            return back()->withErrors(['requester_schedule_id' => 'Jadwal yang sudah lewat tidak dapat ditukar.'])->withInput();
        }
        if ($mine->status === 'published' && $mine->shift !== null) {
            $shiftStart = $mine->shift->startAt($mine->work_date->toDateString());
            if (CompanyTime::now()->diffInSeconds($shiftStart, false) < 24 * 3600) {
                return back()->withErrors([
                    'requester_schedule_id' => 'Pengajuan ditolak otomatis karena jadwal sudah terbit dan kurang dari 24 jam sebelum shift dimulai.',
                ])->withInput();
            }
        }

        if (PeriodLock::isDateLocked($mine->work_date->toDateString()) || PeriodLock::isDateLocked($theirs->work_date->toDateString())) {
            return back()->withErrors(['requester_schedule_id' => 'Periode jadwal ini sudah dikunci.']);
        }

        // Both orientations of a pair must be checked: A->B and B->A reuse the
        // same two schedule ids in opposite columns, and a third swap sharing
        // only one side is just as invalid. `approved` stays in the list because
        // an approved swap already consumed both schedules.
        $conflictingStatuses = ['pending_partner', 'pending_approval', 'approved'];

        $duplicate = ShiftSwap::query()
            ->whereIn('status', $conflictingStatuses)
            ->where(function ($query) use ($mine, $theirs) {
                $query
                    ->whereIn('requester_schedule_id', [$mine->id, $theirs->id])
                    ->orWhereIn('partner_schedule_id', [$mine->id, $theirs->id]);
            })
            ->exists();

        if ($duplicate) {
            return back()->withErrors(['requester_schedule_id' => 'Salah satu jadwal sudah terlibat dalam pengajuan tukar shift aktif.'])->withInput();
        }

        $swap = ShiftSwap::query()->create([
            'requester_id' => $employee->id,
            'partner_id' => $theirs->employee_id,
            'requester_schedule_id' => $mine->id,
            'partner_schedule_id' => $theirs->id,
            'reason' => $data['reason'],
            'status' => 'pending_partner',
        ]);

        AuditLog::record('shift_swap.requested', $swap, [], [
            'work_date' => $mine->work_date->toDateString(),
            'partner_id' => $theirs->employee_id,
        ]);

        $notifier->employee(
            $theirs->employee,
            'Permintaan tukar shift',
            "{$employee->name} ingin menukar shift pada ".$mine->work_date->translatedFormat('d M Y').'. Buka untuk menerima atau menolak.',
            '/shift-swaps',
            'shift_swap',
        );

        return back()->with('success', 'Permintaan tukar shift dikirim ke rekan kerja.');
    }

    public function accept(Request $request, ShiftSwap $swap, WorkflowNotifier $notifier): RedirectResponse
    {
        abort_if($swap->status !== 'pending_partner', 403);
        $this->authorize('acceptAsPartner', $swap);

        if (PeriodLock::isDateLocked($swap->requesterSchedule->work_date->toDateString()) || PeriodLock::isDateLocked($swap->partnerSchedule->work_date->toDateString())) {
            return back()->with('error', 'Periode jadwal ini sudah dikunci.');
        }

        $conflict = StatusTransition::run($swap, ['pending_partner'], 'pending_approval', [
            'partner_accepted_at' => now('UTC'),
        ], function (ShiftSwap $locked): void {
            AuditLog::record('shift_swap.partner_accepted', $locked, ['status' => 'pending_partner'], ['status' => 'pending_approval']);
        });

        if ($conflict === null) {
            return back()->with('error', 'Permintaan tukar shift ini sudah diproses.');
        }

        $notifier->approvers(
            $swap->requester,
            'Tukar shift menunggu persetujuan',
            'Rekan kerja menerima tukar shift untuk '.$swap->requesterSchedule->work_date->translatedFormat('d M Y').'.',
            '/shift-swaps',
            'shift_swap',
        );

        return back()->with('success', 'Permintaan diterima, menunggu persetujuan atasan.');
    }

    public function approve(Request $request, ShiftSwap $swap, RecalculateAttendanceDay $recalculator, DetectScheduleConflicts $conflicts, WorkflowNotifier $notifier): RedirectResponse
    {
        // Approval rewrites both published schedules, so the publication authority
        // is checked before anything is read, not only by the policy.
        $this->authorize('approve', $swap);

        if ($swap->status !== 'pending_approval') {
            return back()->with('error', 'Tukar shift belum diterima rekan kerja atau sudah diproses.');
        }

        if (PeriodLock::isDateLocked($swap->requesterSchedule->work_date->toDateString()) || PeriodLock::isDateLocked($swap->partnerSchedule->work_date->toDateString())) {
            return back()->with('error', 'Periode jadwal ini sudah dikunci. Tukar shift tidak dapat disetujui.');
        }

        $mineConflicts = $conflicts->execute($swap->requester_id, $swap->requesterSchedule->work_date->toDateString(), $swap->requester_schedule_id);
        $partnerConflicts = $conflicts->execute($swap->partner_id, $swap->partnerSchedule->work_date->toDateString(), $swap->partner_schedule_id);
        if ($conflicts->hasBlocking($mineConflicts) || $conflicts->hasBlocking($partnerConflicts)) {
            return back()->with('error', 'Tukar shift ditolak karena menimbulkan bentrok jadwal.');
        }

        $applied = null;

        try {
            $applied = StatusTransition::run($swap, ['pending_approval'], 'approved', [
                'approved_by' => $request->user()->id,
                'approved_at' => now('UTC'),
            ], function (ShiftSwap $locked) use ($recalculator, $conflicts): void {
                $mine = $locked->requesterSchedule;
                $theirs = $locked->partnerSchedule;

                // Re-check inside the lock: a schedule may have changed while this
                // request waited, and the pre-checks above ran on a stale copy.
                $mineNow = $conflicts->execute($locked->requester_id, $mine->work_date->toDateString(), $mine->id);
                $theirsNow = $conflicts->execute($locked->partner_id, $theirs->work_date->toDateString(), $theirs->id);
                if ($conflicts->hasBlocking($mineNow) || $conflicts->hasBlocking($theirsNow)) {
                    throw new \RuntimeException('swap_conflict');
                }

                // Approving must never publish a draft schedule; both sides must
                // still be published when the decision is applied.
                if ($mine->status !== 'published' || $theirs->status !== 'published') {
                    throw new \RuntimeException('swap_unpublished');
                }

                // Capture both sides before mutating either schedule. Reading
                // getOriginal() after an update is fragile because Eloquent may
                // already have synced the original attributes.
                $mineShift = $mine->shift_id;
                $mineLocation = $mine->work_location_id;
                $theirsShift = $theirs->shift_id;
                $theirsLocation = $theirs->work_location_id;

                $mine->update([
                    'shift_id' => $theirsShift,
                    'work_location_id' => $theirsLocation,
                ]);
                $theirs->update([
                    'shift_id' => $mineShift,
                    'work_location_id' => $mineLocation,
                ]);

                foreach ([$locked->requester, $locked->partner] as $employee) {
                    $recalculator->execute($employee, $mine->work_date->toDateString(), true);
                }

                AuditLog::record('shift_swap.approved', $locked, ['status' => 'pending_approval'], ['status' => 'approved']);
            });
        } catch (\Throwable $exception) {
            if (StatusTransition::lost($exception)) {
                return back()->with('error', 'Tukar shift sudah diproses oleh pengguna lain.');
            }

            if ($exception instanceof \RuntimeException && $exception->getMessage() === 'swap_conflict') {
                return back()->with('error', 'Tukar shift ditolak karena menimbulkan bentrok jadwal.');
            }

            if ($exception instanceof \RuntimeException && $exception->getMessage() === 'swap_unpublished') {
                return back()->with('error', 'Tukar shift hanya dapat disetujui bila kedua jadwal masih terbit.');
            }

            throw $exception;
        }

        if ($applied === null) {
            return back()->with('error', 'Tukar shift sudah diproses oleh pengguna lain.');
        }

        $date = $swap->requesterSchedule->work_date->translatedFormat('d M Y');
        foreach ([$swap->requester, $swap->partner] as $employee) {
            $notifier->employee($employee, 'Tukar shift disetujui', 'Tukar shift tanggal '.$date.' telah disetujui.', '/shift-swaps', 'shift_swap');
        }

        return back()->with('success', 'Tukar shift disetujui dan jadwal diperbarui.');
    }

    public function reject(Request $request, ShiftSwap $swap, WorkflowNotifier $notifier): RedirectResponse
    {
        // An approved swap has already exchanged both schedules. Rejecting it
        // used to leave the swapped schedules in place with a "rejected" label,
        // so only still-undecided swaps may be rejected.
        if (! in_array($swap->status, ['pending_partner', 'pending_approval'], true)) {
            return back()->with('error', 'Tukar shift ini sudah diproses dan tidak dapat ditolak.');
        }

        $this->authorize('reject', $swap);

        $data = $request->validate(['rejection_note' => ['required', 'string', 'max:1000']]);

        $rejected = StatusTransition::run($swap, ['pending_partner', 'pending_approval'], 'rejected', [
            'approved_by' => $request->user()->id,
            'approved_at' => now('UTC'),
            'rejection_note' => $data['rejection_note'],
        ], function (ShiftSwap $locked) use ($data): void {
            AuditLog::record('shift_swap.rejected', $locked, [], [
                'status' => 'rejected',
                'rejection_note' => $data['rejection_note'],
            ]);
        });

        if ($rejected === null) {
            return back()->with('error', 'Tukar shift sudah diproses oleh pengguna lain.');
        }

        // Both employees need the decision: either side may have been waiting.
        foreach (array_unique([$swap->requester?->id, $swap->partner?->id]) as $employeeId) {
            $employee = $employeeId === $swap->requester?->id ? $swap->requester : $swap->partner;
            if ($employee !== null) {
                $notifier->employee($employee, 'Tukar shift ditolak', 'Tukar shift ditolak: '.$data['rejection_note'], '/shift-swaps', 'shift_swap');
            }
        }

        return back()->with('success', 'Tukar shift ditolak.');
    }

    public function cancel(Request $request, ShiftSwap $swap): RedirectResponse
    {
        if (! in_array($swap->status, ['pending_partner', 'pending_approval'], true)) {
            return back()->with('error', 'Pengajuan ini tidak dapat dibatalkan.');
        }

        $this->authorize('cancel', $swap);

        $cancelled = StatusTransition::run($swap, ['pending_partner', 'pending_approval'], 'cancelled', [], function (ShiftSwap $locked): void {
            AuditLog::record('shift_swap.cancelled', $locked, [], ['status' => 'cancelled']);
        });

        if ($cancelled === null) {
            return back()->with('error', 'Pengajuan ini sudah diproses dan tidak dapat dibatalkan.');
        }

        return back()->with('success', 'Permintaan tukar shift dibatalkan.');
    }

    /**
     * Pembatalan khusus untuk tukar shift yang SUDAH disetujui.
     *
     * Menolak biasa tidak boleh dipakai di sini: jadwalnya sudah benar-benar
     * tertukar, sehingga label "rejected" akan bertentangan dengan jadwal nyata.
     * Alur ini mengembalikan kedua shift ke pemiliknya, menghitung ulang absensi
     * kedua karyawan, dan mencatat jejak audit sebelum/sesudah.
     */
    public function revoke(
        Request $request,
        ShiftSwap $swap,
        RecalculateAttendanceDay $recalculator,
        WorkflowNotifier $notifier,
    ): RedirectResponse {
        // Membalik jadwal sama dengan menerbitkan perubahan jadwal.
        abort_unless(
            $request->user()->can('shift_swap.approve') && $request->user()->can('schedule.publish'),
            403,
        );

        if ($swap->status !== 'approved') {
            return back()->with('error', 'Hanya tukar shift yang sudah disetujui dapat dibatalkan.');
        }

        $data = $request->validate(['reversal_note' => ['required', 'string', 'max:1000']]);

        $mine = $swap->requesterSchedule;
        $theirs = $swap->partnerSchedule;

        if ($mine === null || $theirs === null) {
            return back()->with('error', 'Jadwal tukar shift ini tidak lengkap dan tidak dapat dibalik.');
        }

        $workDate = $mine->work_date->toDateString();

        if (PeriodLock::isDateLocked($workDate) || PeriodLock::isDateLocked($theirs->work_date->toDateString())) {
            return back()->with('error', 'Periode absensi ini sudah dikunci. Tukar shift tidak dapat dibatalkan.');
        }

        $reverted = null;

        try {
            $reverted = StatusTransition::run($swap, ['approved'], 'cancelled', [
                'rejection_note' => $data['reversal_note'],
            ], function (ShiftSwap $locked) use ($recalculator): void {
                $mineSchedule = $locked->requesterSchedule;
                $theirSchedule = $locked->partnerSchedule;

                // Tukarkan kembali shift dan lokasi persis seperti semula.
                $mineShift = $mineSchedule->shift_id;
                $mineLocation = $mineSchedule->work_location_id;

                $mineSchedule->update([
                    'shift_id' => $theirSchedule->shift_id,
                    'work_location_id' => $theirSchedule->work_location_id,
                ]);
                $theirSchedule->update([
                    'shift_id' => $mineShift,
                    'work_location_id' => $mineLocation,
                ]);

                foreach ([$locked->requester, $locked->partner] as $employee) {
                    $recalculator->execute($employee, $mineSchedule->work_date->toDateString(), true);
                }

                AuditLog::record('shift_swap.reverted', $locked, ['status' => 'approved'], [
                    'status' => 'cancelled',
                    'reversal_note' => $this->reversalNoteFor($locked),
                ]);
            });
        } catch (\Throwable $exception) {
            if (StatusTransition::lost($exception)) {
                return back()->with('error', 'Tukar shift sudah diproses oleh pengguna lain.');
            }

            throw $exception;
        }

        if ($reverted === null) {
            return back()->with('error', 'Tukar shift sudah diproses oleh pengguna lain.');
        }

        $date = $mine->work_date->translatedFormat('d M Y');
        foreach ([$swap->requester, $swap->partner] as $employee) {
            if ($employee !== null) {
                $notifier->employee($employee, 'Tukar shift dibatalkan', 'Tukar shift tanggal '.$date.' dibatalkan: '.$data['reversal_note'], '/shift-swaps', 'shift_swap');
            }
        }

        return back()->with('success', 'Tukar shift dibatalkan dan jadwal dikembalikan ke semula.');
    }

    private function reversalNoteFor(ShiftSwap $swap): ?string
    {
        return $swap->rejection_note;
    }
}
