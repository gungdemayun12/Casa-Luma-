<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\PeriodLock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PeriodLockController extends Controller
{
    public function lock(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('period.lock'), 403);

        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $existing = PeriodLock::query()->where('period', $data['period'])->first();
        if ($existing?->status === 'locked') {
            return back()->with('error', 'Periode ini sudah dikunci.');
        }

        PeriodLock::query()->updateOrCreate(
            ['company_id' => Company::current()?->id, 'period' => $data['period']],
            [
                'status' => 'locked',
                'locked_by' => $request->user()->id,
                'locked_at' => now('UTC'),
                'unlocked_by' => null,
                'unlocked_at' => null,
                'unlock_reason' => null,
            ],
        );

        AuditLog::record('period.locked', null, [], ['period' => $data['period']]);

        return back()->with('success', 'Periode '.$data['period'].' dikunci. Absensi dan jadwal tidak dapat diubah.');
    }

    public function unlock(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('period.unlock'), 403);

        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $lock = PeriodLock::query()->where('period', $data['period'])->where('status', 'locked')->first();
        if (! $lock) {
            return back()->with('error', 'Periode ini tidak sedang dikunci.');
        }

        $lock->update([
            'status' => 'unlocked',
            'unlocked_by' => $request->user()->id,
            'unlocked_at' => now('UTC'),
            'unlock_reason' => $data['reason'],
        ]);

        AuditLog::record('period.unlocked', $lock, ['status' => 'locked'], [
            'status' => 'unlocked',
            'reason' => $data['reason'],
        ]);

        return back()->with('success', 'Kunci periode dibuka. Semua perubahan akan tercatat di audit log.');
    }
}
