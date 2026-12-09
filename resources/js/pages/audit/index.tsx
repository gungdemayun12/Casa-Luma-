import { EmptyState } from '@/components/hadir/empty-state';
import { FilterBar, FilterField, NativeSelect, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { Pagination } from '@/components/hadir/pagination';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/hadir';
import { Paginator } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Download, ShieldCheck, ShieldX } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Log {
    id: number;
    action: string;
    subject_type: string | null;
    subject_id: number | null;
    actor: { id: number; name: string; email: string } | null;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    ip_address: string | null;
    request_id: string | null;
    previous_hash: string | null;
    entry_hash: string | null;
    created_at: string | null;
}

interface Props {
    logs: Paginator<Log>;
    filters: { search: string; action: string; from: string; to: string };
    actions: string[];
    stats: { total: number; today: number };
}

function pretty(value: Record<string, unknown> | null): string {
    if (!value || Object.keys(value).length === 0) return '—';
    return JSON.stringify(value, null, 2);
}

export default function AuditIndex({ logs, filters, actions, stats }: Props) {
    const [verifying, setVerifying] = useState(false);
    const [verified, setVerified] = useState<boolean | null>(null);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const params: Record<string, string> = {};
        data.forEach((value, key) => {
            const text = String(value);
            if (text) params[key] = text;
        });
        router.get('/audit', params, { preserveState: true, preserveScroll: true });
    };

    const verify = () => {
        setVerifying(true);
        router.post(
            '/audit/verify',
            {},
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { success?: string | null; error?: string | null } }).flash;
                    setVerified(Boolean(flash?.success));
                },
                onFinish: () => setVerifying(false),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Audit log', href: '/audit' }]}>
            <Head title="Audit log" />
            <PageShell wide>
                <PageHeader
                    eyebrow="Sistem"
                    title="Audit log"
                    description="Jejak perubahan dengan rantai hash. Verifikasi memastikan tidak ada entri yang diubah di luar sistem."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button className="min-h-11" variant="outline" onClick={verify} disabled={verifying}>
                                <ShieldCheck /> {verifying ? 'Memverifikasi...' : 'Verifikasi rantai'}
                            </Button>
                            <Button className="min-h-11" variant="outline" asChild>
                                <a href="/audit/export?format=excel">
                                    <Download /> Ekspor Excel
                                </a>
                            </Button>
                            <Button className="min-h-11" asChild>
                                <a href="/audit/export">
                                    <Download /> Ekspor CSV
                                </a>
                            </Button>
                        </div>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard label="Total entri" value={stats.total.toLocaleString('id-ID')} icon={ShieldCheck} hint="Sepanjang waktu" />
                    <StatCard label="Entri hari ini" value={stats.today.toLocaleString('id-ID')} icon={ShieldCheck} tone="info" hint="Waktu UTC" />
                    <StatCard
                        label="Status integritas"
                        value={verified === null ? 'Belum dicek' : verified ? 'Valid' : 'Bermasalah'}
                        icon={verified === false ? ShieldX : ShieldCheck}
                        tone={verified === null ? 'neutral' : verified ? 'success' : 'danger'}
                        hint={verified === null ? 'Jalankan verifikasi' : verified ? 'Rantai hash utuh' : 'Segera periksa entri'}
                    />
                </div>

                {verified === false && (
                    <div className="border-danger/25 bg-danger-soft text-danger rounded-xl border px-4 py-3 text-[12px]">
                        Rantai hash rusak. Ekspor log segera dan hubungi administrator keamanan.
                    </div>
                )}

                <FilterBar onSubmit={submit} onReset={() => router.get('/audit', {}, { preserveState: true })}>
                    <FilterField label="Cari" htmlFor="audit-search">
                        <TextInput id="audit-search" name="search" defaultValue={filters.search} placeholder="Aksi, subjek, atau ID" />
                    </FilterField>
                    <FilterField label="Aksi" htmlFor="audit-action">
                        <NativeSelect id="audit-action" name="action" defaultValue={filters.action}>
                            <option value="">Semua aksi</option>
                            {actions.map((action) => (
                                <option key={action} value={action}>
                                    {action}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Dari" htmlFor="audit-from">
                        <TextInput id="audit-from" type="date" name="from" defaultValue={filters.from} />
                    </FilterField>
                    <FilterField label="Sampai" htmlFor="audit-to">
                        <TextInput id="audit-to" type="date" name="to" defaultValue={filters.to} />
                    </FilterField>
                </FilterBar>

                <SectionCard title={`${logs.total.toLocaleString('id-ID')} entri audit`} bleed>
                    {logs.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={ShieldCheck}
                                title="Tidak ada entri audit"
                                description="Ubah filter tanggal atau kata kunci pencarian."
                            />
                        </div>
                    ) : (
                        <ul className="divide-y">
                            {logs.data.map((log) => (
                                <li key={log.id} className="px-5 py-3.5">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <StatusBadge tone="neutral">#{log.id}</StatusBadge>
                                                <p className="mono text-[12px] font-semibold">{log.action}</p>
                                            </div>
                                            <p className="text-muted-foreground mt-1 text-[11px]">
                                                {log.actor ? `${log.actor.name} (${log.actor.email})` : 'Sistem'} · {formatDateTime(log.created_at)} ·{' '}
                                                {log.ip_address ?? 'IP tidak tercatat'}
                                            </p>
                                            <p className="text-muted-foreground mono mt-0.5 text-[10px]">
                                                {log.subject_type ?? 'tanpa subjek'} {log.subject_id ? `#${log.subject_id}` : ''}
                                            </p>
                                        </div>
                                    </div>
                                    <details className="mt-2 text-[11px]">
                                        <summary className="text-muted-foreground cursor-pointer">Lihat perubahan & hash</summary>
                                        <div className="mt-2 grid gap-2 lg:grid-cols-2">
                                            <div>
                                                <p className="text-muted-foreground mb-1 text-[10px] font-semibold tracking-wide uppercase">
                                                    Sebelum
                                                </p>
                                                <pre className="bg-muted/40 max-h-48 overflow-auto rounded-lg border p-2 text-[10px] leading-relaxed">
                                                    {pretty(log.before)}
                                                </pre>
                                            </div>
                                            <div>
                                                <p className="text-muted-foreground mb-1 text-[10px] font-semibold tracking-wide uppercase">
                                                    Sesudah
                                                </p>
                                                <pre className="bg-muted/40 max-h-48 overflow-auto rounded-lg border p-2 text-[10px] leading-relaxed">
                                                    {pretty(log.after)}
                                                </pre>
                                            </div>
                                        </div>
                                        <dl className="mt-2 grid gap-1 text-[10px]">
                                            <div className="flex gap-2">
                                                <dt className="text-muted-foreground w-24 shrink-0">Hash entri</dt>
                                                <dd className="mono break-all">{log.entry_hash ?? '—'}</dd>
                                            </div>
                                            <div className="flex gap-2">
                                                <dt className="text-muted-foreground w-24 shrink-0">Hash sebelumnya</dt>
                                                <dd className="mono break-all">{log.previous_hash ?? '—'}</dd>
                                            </div>
                                            <div className="flex gap-2">
                                                <dt className="text-muted-foreground w-24 shrink-0">Request ID</dt>
                                                <dd className="mono break-all">{log.request_id ?? '—'}</dd>
                                            </div>
                                        </dl>
                                    </details>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination paginator={logs} label="entri" />
                </SectionCard>
            </PageShell>
        </AppLayout>
    );
}
