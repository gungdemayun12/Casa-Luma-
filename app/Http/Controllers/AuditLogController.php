<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\Export\Csv;
use App\Support\Export\Excel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    /**
     * Single-company scope decision (covered in docs/RENCANA-PERBAIKAN-BERTAHAP.md):
     * the application is installed for one company, so the audit trail is read
     * as one company-wide trail. The remaining isolation is therefore
     * permission based, not tenant based: only holders of audit.view (super
     * admin, hr admin, auditor) may read or export it, and the hash chain stays
     * global and verifiable. Support for true multi-company tenancy would
     * require an attributed company_id column; it is explicitly out of scope
     * here and must not be assumed.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AuditLog::class);

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'action' => (string) $request->query('action', ''),
            'from' => (string) $request->query('from', now('UTC')->subDays(30)->toDateString()),
            'to' => (string) $request->query('to', now('UTC')->toDateString()),
        ];

        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $q->where(fn ($inner) => $inner->where('action', 'like', $term)
                    ->orWhere('subject_type', 'like', $term)
                    ->orWhere('subject_id', 'like', $term));
            })
            ->when($filters['action'] !== '', fn ($q) => $q->where('action', $filters['action']))
            ->whereBetween(DB::raw('date(created_at)'), [$filters['from'], $filters['to']])
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'actor' => $log->actor?->only(['id', 'name', 'email']),
                'before' => $log->before,
                'after' => $log->after,
                'ip_address' => $log->ip_address,
                'request_id' => $log->request_id,
                'previous_hash' => $log->previous_hash,
                'entry_hash' => $log->entry_hash,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $actions = AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action');

        return Inertia::render('audit/index', [
            'logs' => $logs,
            'filters' => $filters,
            'actions' => $actions,
            'stats' => [
                'total' => AuditLog::query()->count(),
                'today' => AuditLog::query()->whereDate('created_at', now('UTC')->toDateString())->count(),
            ],
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', AuditLog::class);

        $valid = AuditLog::verifyChain();

        return back()->with(
            $valid ? 'success' : 'error',
            $valid
                ? 'Rantai hash audit log valid. Tidak ada entri yang berubah.'
                : 'Rantai hash audit log rusak. Periksa entri yang ditandai.',
        );
    }

    public function export(Request $request)
    {
        $this->authorize('export', AuditLog::class);

        $format = strtolower((string) $request->query('format', 'csv'));

        $headers = ['Waktu', 'Aktor', 'Aksi', 'Subjek', 'ID subjek', 'Sebelum', 'Sesudah', 'IP', 'Hash'];
        $rows = AuditLog::query()
            ->with('actor:id,name')
            ->orderByDesc('id')
            ->limit(5000)
            ->get()
            ->map(fn (AuditLog $log) => [
                $log->created_at?->toIso8601String(),
                $log->actor?->name,
                $log->action,
                $log->subject_type,
                $log->subject_id,
                json_encode($log->before, JSON_UNESCAPED_UNICODE),
                json_encode($log->after, JSON_UNESCAPED_UNICODE),
                $log->ip_address,
                $log->entry_hash,
            ]);

        if ($format === 'excel') {
            return Excel::stream(
                'Audit Log Sistem',
                'Maksimal 5.000 entri terbaru dengan jejak hash integritas',
                $headers,
                $rows,
                'audit-log-'.now()->format('Ymd-His').'.xls',
            );
        }

        return Csv::stream(
            $headers,
            $rows,
            'audit-log-'.now()->format('Ymd-His').'.csv',
        );
    }
}
