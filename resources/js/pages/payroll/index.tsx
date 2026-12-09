import { ActionDialog } from '@/components/hadir/action-dialog';
import { EmptyState } from '@/components/hadir/empty-state';
import { Field, FilterBar, FilterField, InlineAlert, NativeSelect, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatMonth, formatRupiah, payrollMeta } from '@/lib/hadir';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Calculator, Lock, LockOpen, ReceiptText, ShieldCheck, Wallet } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Run {
    id: number;
    period: string;
    status: string;
    revision: number;
    items_count: number;
    total_gross: number;
    total_deductions: number;
    total_net: number;
    creator: { id: number; name: string } | null;
    approver: { id: number; name: string } | null;
    approved_at: string | null;
    cancel_reason: string | null;
    parent_id: number | null;
}

interface LockRecord {
    id: number;
    period: string;
    status: string;
    locked_at: string | null;
    locked_by: { id: number; name: string } | null;
    unlock_reason: string | null;
}

interface Props {
    runs: Run[];
    locks: LockRecord[];
    periods: { value: string; label: string }[];
    settings: {
        hours_per_day: number;
        late_factor: number;
        overtime_weekday_factor: number;
        overtime_holiday_factor: number;
        overtime_day_off_factor: number;
        rounding: number;
        attendance_allowance: number;
        late_threshold_minutes: number;
    };
    permissions: { manage: boolean; approve: boolean; export: boolean; lock: boolean; unlock: boolean; settings: boolean };
}

export default function PayrollIndex({ runs, locks, periods, settings, permissions }: Props) {
    const [generateOpen, setGenerateOpen] = useState(false);
    const [lockOpen, setLockOpen] = useState(false);
    const [unlockTarget, setUnlockTarget] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [query, setQuery] = useState('');
    const [statusFilter, setStatusFilter] = useState('');

    const generateForm = useForm({ period: periods[0]?.value ?? '' });
    const lockForm = useForm({ period: periods[0]?.value ?? '' });

    const lockedPeriods = new Set(locks.filter((lock) => lock.status === 'locked').map((lock) => lock.period));
    const latestApproved = runs.find((run) => run.status === 'approved');

    const term = query.trim().toLowerCase();
    const filteredRuns = runs.filter((run) => {
        const matchStatus = statusFilter === '' || run.status === statusFilter;
        const matchQuery =
            term === '' ||
            formatMonth(run.period).toLowerCase().includes(term) ||
            run.period.includes(term) ||
            (run.creator?.name ?? '').toLowerCase().includes(term) ||
            (run.approver?.name ?? '').toLowerCase().includes(term);
        return matchStatus && matchQuery;
    });

    const submitGenerate = (event: FormEvent) => {
        event.preventDefault();
        generateForm.post('/payroll', { onSuccess: () => setGenerateOpen(false) });
    };

    const submitLock = (event: FormEvent) => {
        event.preventDefault();
        lockForm.post('/period-locks', { preserveScroll: true, onSuccess: () => setLockOpen(false) });
    };

    const submitUnlock = (reason: string) => {
        if (!unlockTarget) return;
        setProcessing(true);
        router.post(
            '/period-locks/unlock',
            { period: unlockTarget, reason },
            { preserveScroll: true, onSuccess: () => setUnlockTarget(null), onFinish: () => setProcessing(false) },
        );
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Payroll', href: '/payroll' }]}>
            <Head title="Payroll" />
            <PageShell wide>
                <PageHeader
                    eyebrow="Payroll"
                    title="Penggajian"
                    description="Payroll hanya dihitung dari periode terkunci. Run yang disetujui bersifat final; perubahan memerlukan pembatalan dan revisi baru."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {permissions.lock && (
                                <Button className="min-h-11" variant="outline" onClick={() => setLockOpen(true)}>
                                    <Lock /> Kunci periode
                                </Button>
                            )}
                            {permissions.manage && (
                                <Button className="min-h-11" onClick={() => setGenerateOpen(true)}>
                                    <Calculator /> Buat payroll
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Total run" value={runs.length} icon={ReceiptText} hint="Termasuk revisi" />
                    <StatCard
                        label="Run disetujui"
                        value={runs.filter((run) => run.status === 'approved').length}
                        icon={ShieldCheck}
                        tone="success"
                        hint="Final dan tidak dapat diubah"
                    />
                    <StatCard
                        label="Neto terakhir disetujui"
                        value={latestApproved ? formatRupiah(latestApproved.total_net, { compact: true }) : '—'}
                        icon={Wallet}
                        tone="info"
                        hint={latestApproved ? formatMonth(latestApproved.period) : 'Belum ada run disetujui'}
                    />
                    <StatCard
                        label="Periode terkunci"
                        value={lockedPeriods.size}
                        icon={Lock}
                        tone={lockedPeriods.size > 0 ? 'warning' : 'neutral'}
                        hint="Mencegah perubahan absensi"
                    />
                </div>

                <FilterBar
                    onSubmit={(event) => event.preventDefault()}
                    onReset={() => {
                        setQuery('');
                        setStatusFilter('');
                    }}
                    actions={<span className="text-muted-foreground text-[11px]">Filter diterapkan otomatis</span>}
                >
                    <FilterField label="Cari periode / pembuat" htmlFor="payroll-search" className="sm:max-w-[260px]">
                        <TextInput
                            id="payroll-search"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="Mis. Desember 2026 atau nama"
                        />
                    </FilterField>
                    <FilterField label="Status" htmlFor="payroll-status">
                        <NativeSelect id="payroll-status" value={statusFilter} onChange={(event) => setStatusFilter(event.target.value)}>
                            <option value="">Semua status</option>
                            <option value="draft">Draf</option>
                            <option value="pending">Menunggu persetujuan</option>
                            <option value="approved">Disetujui</option>
                            <option value="cancelled">Dibatalkan</option>
                        </NativeSelect>
                    </FilterField>
                </FilterBar>

                <SectionCard title="Run payroll" description="Setiap revisi disimpan agar jejak perubahan tetap utuh." bleed>
                    {filteredRuns.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={ReceiptText}
                                title={runs.length === 0 ? 'Belum ada run payroll' : 'Tidak ada run yang cocok'}
                                description={
                                    runs.length === 0
                                        ? 'Kunci periode terlebih dahulu lalu buat payroll dari data absensi yang final.'
                                        : 'Ubah kata kunci atau filter status untuk menemukan run payroll.'
                                }
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {filteredRuns.map((run) => (
                                <Link
                                    key={run.id}
                                    href={`/payroll/${run.id}`}
                                    className="hover:bg-muted/50 focus-visible:ring-ring grid gap-3 px-5 py-4 transition-colors focus-visible:ring-2 md:grid-cols-[1.2fr_1fr_1.4fr_auto] md:items-center"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {formatMonth(run.period)}{' '}
                                            <span className="mono text-muted-foreground text-[11px]">revisi {run.revision}</span>
                                        </p>
                                        <p className="text-muted-foreground mt-0.5 text-[11px]">
                                            {run.items_count} karyawan · dibuat {run.creator?.name ?? 'sistem'}
                                        </p>
                                    </div>
                                    <div>
                                        <StatusBadge meta={payrollMeta(run.status)} />
                                        {run.cancel_reason && <p className="text-danger mt-1 text-[10px]">{run.cancel_reason}</p>}
                                    </div>
                                    <div className="text-[12px]">
                                        <p className="mono tabular">
                                            Bruto {formatRupiah(run.total_gross)} · Potongan {formatRupiah(run.total_deductions)}
                                        </p>
                                        <p className="mono tabular mt-0.5 font-semibold">Neto {formatRupiah(run.total_net)}</p>
                                    </div>
                                    <div className="text-muted-foreground text-[11px] md:text-right">
                                        {run.approver ? (
                                            <>
                                                Disetujui {run.approver.name}
                                                <br />
                                                {run.approved_at ? formatDateTime(run.approved_at) : ''}
                                            </>
                                        ) : (
                                            'Belum disetujui'
                                        )}
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}
                </SectionCard>

                <div className="grid items-start gap-6 xl:grid-cols-[1.4fr_1fr]">
                    <SectionCard title="Kunci periode" description="Periode terkunci menahan perubahan absensi, jadwal, dan koreksi." bleed>
                        {locks.length === 0 ? (
                            <div className="p-5">
                                <EmptyState
                                    compact
                                    icon={Lock}
                                    title="Belum ada periode dikunci"
                                    description="Kunci periode setelah absensi selesai ditinjau."
                                />
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {locks.map((lock) => (
                                    <li key={lock.id} className="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                                        <div>
                                            <p className="text-[13px] font-medium">{formatMonth(lock.period)}</p>
                                            <p className="text-muted-foreground text-[11px]">
                                                {lock.status === 'locked'
                                                    ? `Dikunci ${lock.locked_by?.name ?? 'sistem'}`
                                                    : `Dibuka ${lock.locked_by?.name ?? 'sistem'}`}
                                                {lock.unlock_reason ? ` · ${lock.unlock_reason}` : ''}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <StatusBadge tone={lock.status === 'locked' ? 'warning' : 'neutral'}>
                                                {lock.status === 'locked' ? 'Terkunci' : 'Dibuka'}
                                            </StatusBadge>
                                            {lock.status === 'locked' && permissions.unlock && (
                                                <Button size="sm" variant="outline" onClick={() => setUnlockTarget(lock.period)}>
                                                    <LockOpen /> Buka kunci
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard
                        title="Parameter payroll"
                        description="Berlaku saat payroll dihitung atau dihitung ulang."
                        actions={
                            permissions.settings && (
                                <Button size="sm" variant="outline" asChild>
                                    <Link href="/settings/system">Ubah</Link>
                                </Button>
                            )
                        }
                    >
                        <dl className="grid grid-cols-2 gap-4 text-[12px]">
                            {[
                                ['Jam kerja / hari', `${settings.hours_per_day} jam`],
                                ['Faktor telat', String(settings.late_factor)],
                                ['Lembur hari kerja', String(settings.overtime_weekday_factor)],
                                ['Lembur hari libur', String(settings.overtime_holiday_factor)],
                                ['Lembur hari istirahat', String(settings.overtime_day_off_factor)],
                                ['Pembulatan', formatRupiah(settings.rounding)],
                                ['Tunjangan hadir', formatRupiah(settings.attendance_allowance)],
                                ['Ambang telat', `${settings.late_threshold_minutes} menit`],
                            ].map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-muted-foreground text-[10px]">{label}</dt>
                                    <dd className="mono tabular mt-0.5 font-semibold">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </SectionCard>
                </div>
            </PageShell>

            <Dialog open={generateOpen} onOpenChange={setGenerateOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Buat run payroll</DialogTitle>
                        <DialogDescription>Payroll hanya dapat dibuat dari periode yang sudah dikunci. Run baru berstatus draf.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitGenerate} className="space-y-4">
                        <Field label="Periode" htmlFor="payroll-period" required error={generateForm.errors.period}>
                            <NativeSelect
                                id="payroll-period"
                                value={generateForm.data.period}
                                onChange={(event) => generateForm.setData('period', event.target.value)}
                                required
                            >
                                {periods.map((period) => (
                                    <option key={period.value} value={period.value}>
                                        {period.label} {lockedPeriods.has(period.value) ? '· terkunci' : '· belum dikunci'}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        {!lockedPeriods.has(generateForm.data.period) && generateForm.data.period && (
                            <InlineAlert tone="warning" title="Periode belum dikunci">
                                Kunci periode terlebih dahulu agar angka absensi final sebelum payroll dihitung.
                            </InlineAlert>
                        )}
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setGenerateOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={generateForm.processing}>
                                {generateForm.processing ? 'Menghitung...' : 'Buat draf'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={lockOpen} onOpenChange={setLockOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Kunci periode</DialogTitle>
                        <DialogDescription>
                            Setelah dikunci, absensi dan jadwal pada periode ini tidak dapat diubah sampai kunci dibuka.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitLock} className="space-y-4">
                        <Field label="Periode" htmlFor="lock-period" required error={lockForm.errors.period}>
                            <NativeSelect
                                id="lock-period"
                                value={lockForm.data.period}
                                onChange={(event) => lockForm.setData('period', event.target.value)}
                                required
                            >
                                {periods.map((period) => (
                                    <option key={period.value} value={period.value}>
                                        {period.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <InlineAlert tone="warning">Pastikan seluruh punch dan koreksi sudah ditinjau sebelum mengunci.</InlineAlert>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setLockOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={lockForm.processing}>
                                {lockForm.processing ? 'Mengunci...' : 'Kunci periode'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ActionDialog
                open={unlockTarget !== null}
                onOpenChange={(value) => !value && setUnlockTarget(null)}
                title="Buka kunci periode"
                description={unlockTarget ? `Membuka kunci ${formatMonth(unlockTarget)} memungkinkan perubahan absensi dan jadwal.` : undefined}
                confirmLabel="Buka kunci"
                tone="danger"
                processing={processing}
                requireReason
                reasonLabel="Alasan membuka kunci"
                reasonPlaceholder="Jelaskan alasan operasional yang mendesak"
                minLength={10}
                onSubmit={submitUnlock}
            />
        </AppLayout>
    );
}
