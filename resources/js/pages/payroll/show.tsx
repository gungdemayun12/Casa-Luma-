import { ActionDialog } from '@/components/hadir/action-dialog';
import { EmptyState } from '@/components/hadir/empty-state';
import { FilterBar, FilterField, InlineAlert, TextInput } from '@/components/hadir/filters';
import { KeyValue, KeyValueList } from '@/components/hadir/key-value';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatMonth, formatRupiah, payrollMeta } from '@/lib/hadir';
import { confirmAction } from '@/utils/swal';
import { Head, router } from '@inertiajs/react';
import { BadgeCheck, Calculator, Download, FileText, ReceiptText, Send, Wallet, XCircle } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Line {
    id: number;
    type: string;
    category: string;
    label: string;
    quantity: number;
    rate: number;
    amount: number;
    origin: string | null;
    note: string | null;
}

interface Item {
    id: number;
    employee: {
        id: number;
        name: string;
        employee_code: string;
        department: { id: number; name: string } | null;
        position: { id: number; name: string } | null;
    } | null;
    gross: number;
    deductions: number;
    net: number;
    snapshot: Record<string, unknown> | null;
    lines: Line[];
}

interface Run {
    id: number;
    period: string;
    status: string;
    revision: number;
    total_gross: number;
    total_deductions: number;
    total_net: number;
    created_by: number;
    creator: { id: number; name: string } | null;
    approver: { id: number; name: string } | null;
    approved_at: string | null;
    cancel_reason: string | null;
}

const SNAPSHOT_LABELS: Record<string, string> = {
    present_days: 'Hari hadir',
    absent_days: 'Hari absen',
    late_minutes: 'Menit telat',
    overtime_minutes: 'Menit lembur',
    leave_days: 'Hari cuti',
    worked_minutes: 'Menit kerja',
    scheduled_days: 'Hari terjadwal',
    working_days: 'Hari kerja',
    entitled_days: 'Hari diperhitungkan',
    unpaid_leave_days: 'Cuti tidak dibayar',
    base_salary: 'Gaji pokok',
    fixed_allowance: 'Tunjangan tetap',
    days: 'Catatan harian',
};

function snapshotLabel(key: string): string {
    return SNAPSHOT_LABELS[key] ?? key.replaceAll('_', ' ');
}

function formatSnapshotValue(key: string, value: unknown): string {
    if (value === null || value === undefined) return '—';
    if (key === 'days' && Array.isArray(value)) {
        return `${value.length} hari tercatat`;
    }
    if (key === 'overtime_minutes' && typeof value === 'object' && !Array.isArray(value)) {
        const record = value as Record<string, unknown>;
        const total = Object.values(record).reduce<number>((sum, item) => sum + Number(item ?? 0), 0);
        return `${total.toLocaleString('id-ID')} menit`;
    }
    if ((key === 'base_salary' || key === 'fixed_allowance') && typeof value === 'number') {
        return formatRupiah(value);
    }
    if (typeof value === 'number') {
        return value.toLocaleString('id-ID');
    }
    if (Array.isArray(value)) {
        return `${value.length} item`;
    }
    if (typeof value === 'object') {
        return Object.entries(value as Record<string, unknown>)
            .map(([k, v]) => `${k}: ${String(v ?? 0)}`)
            .join(', ');
    }
    return String(value);
}

export default function PayrollShow({
    run,
    items,
    search,
    can,
}: {
    run: Run;
    items: Item[];
    search: string;
    can: { update: boolean; approve: boolean; export: boolean; cancel: boolean };
}) {
    const [cancelOpen, setCancelOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    const action = async (endpoint: 'recalculate' | 'submit' | 'approve') => {
        const labels = {
            recalculate: 'Hitung ulang payroll ini dari data absensi terbaru?',
            submit: 'Ajukan payroll ini untuk persetujuan?',
            approve: 'Setujui payroll ini? Run yang disetujui tidak dapat dihitung ulang.',
        };
        const res = await confirmAction('Konfirmasi Tindakan', labels[endpoint], 'Ya, lanjutkan');
        if (res.isConfirmed) {
            router.post(`/payroll/${run.id}/${endpoint}`, {}, { preserveScroll: true });
        }
    };

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const term = String(data.get('search') ?? '').trim();
        router.get(`/payroll/${run.id}`, term ? { search: term } : {}, { preserveState: true, preserveScroll: true });
    };

    const submitCancel = (reason: string) => {
        setProcessing(true);
        router.post(
            `/payroll/${run.id}/cancel`,
            { reason },
            { preserveScroll: true, onSuccess: () => setCancelOpen(false), onFinish: () => setProcessing(false) },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Payroll', href: '/payroll' },
                { title: formatMonth(run.period), href: `/payroll/${run.id}` },
            ]}
        >
            <Head title={`Payroll ${formatMonth(run.period)}`} />
            <PageShell wide>
                <PageHeader
                    eyebrow={`Revisi ${run.revision}`}
                    title={`Payroll ${formatMonth(run.period)}`}
                    description={`Dibuat ${run.creator?.name ?? 'sistem'}${run.approver ? ` · disetujui ${run.approver.name}` : ''}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.export && (
                                <>
                                    <Button className="min-h-11" variant="outline" asChild>
                                        <a href={`/payroll/${run.id}/export?format=excel`}>
                                            <Download /> Rekap Excel
                                        </a>
                                    </Button>
                                    <Button className="min-h-11" variant="outline" asChild>
                                        <a href={`/payroll/${run.id}/export-bank?format=excel`}>
                                            <Download /> Bank Excel
                                        </a>
                                    </Button>
                                    <Button className="min-h-11" variant="ghost" asChild>
                                        <a href={`/payroll/${run.id}/export`}>
                                            <Download /> CSV
                                        </a>
                                    </Button>
                                </>
                            )}
                            {can.update && run.status === 'draft' && (
                                <>
                                    <Button className="min-h-11" variant="outline" onClick={() => action('recalculate')}>
                                        <Calculator /> Hitung ulang
                                    </Button>
                                    <Button className="min-h-11" onClick={() => action('submit')}>
                                        <Send /> Ajukan
                                    </Button>
                                </>
                            )}
                            {can.approve && run.status === 'pending' && (
                                <Button className="min-h-11" onClick={() => action('approve')}>
                                    <BadgeCheck /> Setujui
                                </Button>
                            )}
                            {can.cancel && (
                                <Button className="text-danger min-h-11" variant="outline" onClick={() => setCancelOpen(true)}>
                                    <XCircle /> Batalkan persetujuan
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge meta={payrollMeta(run.status)} />
                    {run.approved_at && <span className="text-muted-foreground text-[11px]">Disetujui {formatDateTime(run.approved_at)}</span>}
                </div>

                {run.cancel_reason && (
                    <InlineAlert tone="danger" title="Persetujuan dibatalkan">
                        {run.cancel_reason}
                    </InlineAlert>
                )}

                {run.status === 'approved' && (
                    <InlineAlert tone="success" title="Run final">
                        Payroll ini sudah disetujui dan tidak dapat dihitung ulang. Perubahan memerlukan pembatalan persetujuan yang membuat revisi
                        baru.
                    </InlineAlert>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Karyawan" value={items.length} icon={ReceiptText} hint="Item pada run ini" />
                    <StatCard label="Bruto" value={formatRupiah(run.total_gross)} icon={Wallet} hint="Sebelum potongan" />
                    <StatCard
                        label="Potongan"
                        value={formatRupiah(run.total_deductions)}
                        icon={FileText}
                        tone="warning"
                        hint="Telat, absen, dan lainnya"
                    />
                    <StatCard label="Neto" value={formatRupiah(run.total_net)} icon={BadgeCheck} tone="success" hint="Jumlah dibayarkan" />
                </div>

                <FilterBar onSubmit={submitSearch}>
                    <FilterField label="Cari karyawan" htmlFor="payroll-search" className="sm:max-w-sm">
                        <TextInput id="payroll-search" name="search" defaultValue={search} placeholder="Nama atau kode karyawan" />
                    </FilterField>
                </FilterBar>

                {items.length === 0 ? (
                    <EmptyState
                        icon={ReceiptText}
                        title="Tidak ada item payroll"
                        description="Hitung ulang payroll atau ubah kata kunci pencarian."
                    />
                ) : (
                    <div className="space-y-4">
                        {items.map((item) => (
                            <SectionCard
                                key={item.id}
                                title={item.employee?.name ?? 'Karyawan'}
                                description={`${item.employee?.employee_code ?? '—'} · ${item.employee?.department?.name ?? 'Tanpa departemen'} · ${item.employee?.position?.name ?? 'Tanpa jabatan'}`}
                                actions={
                                    <div className="flex flex-wrap items-center gap-2">
                                        <div className="text-right">
                                            <p className="mono tabular text-[15px] font-semibold">{formatRupiah(item.net)}</p>
                                            <p className="text-muted-foreground text-[10px]">
                                                Bruto {formatRupiah(item.gross)} · Potongan {formatRupiah(item.deductions)}
                                            </p>
                                        </div>
                                        {item.employee && (
                                            <Button size="sm" variant="outline" asChild>
                                                <a href={`/payroll/${run.id}/payslip/${item.employee.id}`} target="_blank" rel="noreferrer">
                                                    <FileText /> Slip PDF
                                                </a>
                                            </Button>
                                        )}
                                    </div>
                                }
                            >
                                <div className="grid gap-5 lg:grid-cols-[1.5fr_1fr]">
                                    <div>
                                        {item.lines.length === 0 ? (
                                            <p className="text-muted-foreground text-[12px]">Tidak ada komponen rincian.</p>
                                        ) : (
                                            <ul className="divide-y text-[12px]">
                                                {item.lines.map((line) => (
                                                    <li key={line.id} className="flex items-start justify-between gap-3 py-2">
                                                        <div className="min-w-0">
                                                            <p className="font-medium">
                                                                {line.label}
                                                                <span className="text-muted-foreground ml-1.5 rounded border px-1 py-0.5 text-[9px] uppercase">
                                                                    {line.category}
                                                                </span>
                                                            </p>
                                                            <p className="text-muted-foreground text-[10px]">
                                                                {line.type === 'earning' ? 'Pendapatan' : 'Potongan'} ·{' '}
                                                                {line.quantity.toLocaleString('id-ID')} × {formatRupiah(line.rate)}
                                                                {line.note ? ` · ${line.note}` : ''}
                                                                {line.origin ? ` · ${line.origin}` : ''}
                                                            </p>
                                                        </div>
                                                        <p
                                                            className={`mono tabular shrink-0 ${line.type === 'earning' ? 'text-success' : 'text-danger'}`}
                                                        >
                                                            {line.type === 'earning' ? '+' : '−'} {formatRupiah(line.amount)}
                                                        </p>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground mb-1 text-[10px] font-semibold tracking-[0.16em] uppercase">
                                            Snapshot absensi
                                        </p>
                                        {item.snapshot && Object.keys(item.snapshot).length > 0 ? (
                                            <KeyValueList>
                                                {Object.entries(item.snapshot)
                                                    .filter(([key]) => key !== 'raw')
                                                    .map(([key, value]) => (
                                                        <KeyValue
                                                            key={key}
                                                            label={snapshotLabel(key)}
                                                            value={formatSnapshotValue(key, value)}
                                                            mono
                                                        />
                                                    ))}
                                            </KeyValueList>
                                        ) : (
                                            <p className="text-muted-foreground text-[12px]">Snapshot tidak tersedia.</p>
                                        )}
                                    </div>
                                </div>
                            </SectionCard>
                        ))}
                    </div>
                )}
            </PageShell>

            <ActionDialog
                open={cancelOpen}
                onOpenChange={setCancelOpen}
                title="Batalkan persetujuan payroll"
                description={`Revisi ${run.revision} tetap tersimpan sebagai riwayat. Sistem akan membuat revisi baru berstatus draf.`}
                confirmLabel="Batalkan & buat revisi"
                tone="danger"
                processing={processing}
                requireReason
                reasonLabel="Alasan pembatalan"
                reasonPlaceholder="Jelaskan alasan pembatalan persetujuan secara jelas"
                minLength={10}
                onSubmit={submitCancel}
            />
        </AppLayout>
    );
}
