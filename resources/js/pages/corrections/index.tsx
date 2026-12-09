import { ActionDialog } from '@/components/hadir/action-dialog';
import { EmptyState } from '@/components/hadir/empty-state';
import { Field, FilterBar, FilterField, InlineAlert, NativeSelect, Textarea, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { Pagination } from '@/components/hadir/pagination';
import { PersonCell } from '@/components/hadir/person';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { formatTime, formatWorkDate, requestMeta } from '@/lib/hadir';
import { Paginator } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ClipboardCheck, FileText, Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Correction {
    id: number;
    work_date: string;
    type: string;
    type_label: string;
    reason: string;
    status: string;
    status_label: string;
    requested_in_at: string | null;
    requested_out_at: string | null;
    employee: { id: number; name: string; employee_code: string; department: { id: number; name: string } | null } | null;
    approver: { id: number; name: string } | null;
    approved_at: string | null;
    rejection_note: string | null;
    attachment_url: string | null;
    can_approve: boolean;
}

interface Props {
    corrections: Paginator<Correction>;
    filters: { status: string; search: string; from: string; to: string };
    types: { value: string; label: string }[];
    statuses: { value: string; label: string }[];
    canRequest: boolean;
    myEmployee: { id: number; name: string } | null;
    correctionWindowDays: number;
}

interface CorrectionForm {
    [key: string]: string | File | null;
    work_date: string;
    type: string;
    requested_in_at: string;
    requested_out_at: string;
    reason: string;
    attachment: File | null;
}

export default function Corrections({ corrections, filters, types, statuses, canRequest, myEmployee, correctionWindowDays }: Props) {
    const [open, setOpen] = useState(false);
    const [decision, setDecision] = useState<{ mode: 'approve' | 'reject'; correction: Correction } | null>(null);
    const [decisionProcessing, setDecisionProcessing] = useState(false);

    const form = useForm<CorrectionForm>({
        work_date: new Date().toISOString().slice(0, 10),
        type: types[0]?.value ?? 'missing_in',
        requested_in_at: '',
        requested_out_at: '',
        reason: '',
        attachment: null,
    });

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const params: Record<string, string> = {};
        data.forEach((value, key) => {
            const text = String(value);
            if (text) params[key] = text;
        });
        router.get('/corrections', params, { preserveState: true, preserveScroll: true });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/corrections', {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    const submitDecision = (note: string) => {
        if (!decision) return;
        setDecisionProcessing(true);
        const endpoint = decision.mode === 'approve' ? 'approve' : 'reject';
        router.post(`/corrections/${decision.correction.id}/${endpoint}`, decision.mode === 'approve' ? { note } : { rejection_note: note }, {
            preserveScroll: true,
            onSuccess: () => setDecision(null),
            onFinish: () => setDecisionProcessing(false),
        });
    };

    const pending = corrections.data.filter((correction) => correction.status === 'pending').length;

    return (
        <AppLayout breadcrumbs={[{ title: 'Koreksi absensi', href: '/corrections' }]}>
            <Head title="Koreksi absensi" />
            <PageShell>
                <PageHeader
                    eyebrow="Pengajuan"
                    title="Koreksi absensi"
                    description="Ajukan perbaikan punch yang hilang atau keliru. Koreksi yang disetujui menghitung ulang absensi hari tersebut."
                    actions={
                        canRequest && (
                            <Button className="min-h-11" onClick={() => setOpen(true)}>
                                <Plus /> Ajukan koreksi
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard label="Total pengajuan" value={corrections.total} icon={ClipboardCheck} hint="Sesuai filter" />
                    <StatCard label="Menunggu" value={pending} icon={FileText} tone="warning" hint="Pada halaman ini" />
                    <StatCard
                        label="Batas pengajuan"
                        value={`${correctionWindowDays} hari`}
                        icon={ClipboardCheck}
                        tone="info"
                        hint="Ke belakang dari hari ini"
                    />
                </div>

                <FilterBar onSubmit={applyFilters} onReset={() => router.get('/corrections', {}, { preserveState: true })}>
                    <FilterField label="Cari karyawan" htmlFor="correction-search" className="sm:max-w-[240px]">
                        <TextInput id="correction-search" name="search" defaultValue={filters.search} placeholder="Nama atau kode karyawan" />
                    </FilterField>
                    <FilterField label="Status" htmlFor="correction-status">
                        <NativeSelect id="correction-status" name="status" defaultValue={filters.status}>
                            <option value="">Semua status</option>
                            {statuses.map((status) => (
                                <option key={status.value} value={status.value}>
                                    {status.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Dari" htmlFor="correction-from">
                        <TextInput id="correction-from" type="date" name="from" defaultValue={filters.from} />
                    </FilterField>
                    <FilterField label="Sampai" htmlFor="correction-to">
                        <TextInput id="correction-to" type="date" name="to" defaultValue={filters.to} />
                    </FilterField>
                </FilterBar>

                <SectionCard title={`${corrections.total.toLocaleString('id-ID')} pengajuan`} bleed>
                    {corrections.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={ClipboardCheck}
                                title="Tidak ada pengajuan koreksi"
                                description={
                                    canRequest
                                        ? 'Gunakan Ajukan koreksi jika ada punch yang perlu diperbaiki.'
                                        : 'Pengajuan dari tim akan tampil di sini.'
                                }
                            />
                        </div>
                    ) : (
                        <ul className="divide-y">
                            {corrections.data.map((correction) => (
                                <li key={correction.id} className="p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <PersonCell
                                                    name={correction.employee?.name ?? 'Karyawan'}
                                                    detail={correction.employee?.employee_code}
                                                    avatar={false}
                                                />
                                                <StatusBadge meta={requestMeta(correction.status)} />
                                            </div>
                                            <p className="text-[13px] font-medium">
                                                {correction.type_label} ·{' '}
                                                {formatWorkDate(correction.work_date, {
                                                    weekday: 'long',
                                                    day: 'numeric',
                                                    month: 'long',
                                                    year: 'numeric',
                                                })}
                                            </p>
                                            <p className="text-muted-foreground text-[12px]">{correction.reason}</p>
                                            <p className="mono text-muted-foreground tabular text-[11px]">
                                                {correction.requested_in_at ? `Masuk ${formatTime(correction.requested_in_at)}` : ''}
                                                {correction.requested_in_at && correction.requested_out_at ? ' · ' : ''}
                                                {correction.requested_out_at ? `Pulang ${formatTime(correction.requested_out_at)}` : ''}
                                            </p>
                                            {correction.approver && (
                                                <p className="text-muted-foreground text-[11px]">
                                                    Diproses oleh {correction.approver.name}
                                                    {correction.approved_at ? ` · ${formatWorkDate(correction.approved_at.slice(0, 10))}` : ''}
                                                </p>
                                            )}
                                            {correction.rejection_note && (
                                                <p className="text-danger text-[11px]">Alasan ditolak: {correction.rejection_note}</p>
                                            )}
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            {correction.attachment_url && (
                                                <Button size="sm" variant="outline" asChild>
                                                    <a href={correction.attachment_url} target="_blank" rel="noreferrer">
                                                        <FileText /> Lampiran
                                                    </a>
                                                </Button>
                                            )}
                                            {correction.can_approve && (
                                                <>
                                                    <Button size="sm" onClick={() => setDecision({ mode: 'approve', correction })}>
                                                        Setujui
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="text-danger"
                                                        onClick={() => setDecision({ mode: 'reject', correction })}
                                                    >
                                                        Tolak
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination paginator={corrections} label="pengajuan" />
                </SectionCard>

                <p className="text-muted-foreground text-[11px]">
                    Batas koreksi {correctionWindowDays} hari ke belakang. Periode yang sudah dikunci tidak dapat dikoreksi.
                </p>
            </PageShell>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Ajukan koreksi absensi</DialogTitle>
                        <DialogDescription>
                            {myEmployee ? `Untuk ${myEmployee.name}` : 'Akun ini belum terhubung ke data karyawan.'}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Tanggal kerja" htmlFor="correction-date" required error={form.errors.work_date}>
                                <TextInput
                                    id="correction-date"
                                    type="date"
                                    value={form.data.work_date}
                                    max={new Date().toISOString().slice(0, 10)}
                                    onChange={(event) => form.setData('work_date', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Jenis koreksi" htmlFor="correction-type" required error={form.errors.type}>
                                <NativeSelect
                                    id="correction-type"
                                    value={form.data.type}
                                    onChange={(event) => form.setData('type', event.target.value)}
                                >
                                    {types.map((type) => (
                                        <option key={type.value} value={type.value}>
                                            {type.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field label="Jam masuk seharusnya" htmlFor="correction-in" error={form.errors.requested_in_at}>
                                <TextInput
                                    id="correction-in"
                                    type="time"
                                    value={form.data.requested_in_at}
                                    onChange={(event) => form.setData('requested_in_at', event.target.value)}
                                />
                            </Field>
                            <Field label="Jam pulang seharusnya" htmlFor="correction-out" error={form.errors.requested_out_at}>
                                <TextInput
                                    id="correction-out"
                                    type="time"
                                    value={form.data.requested_out_at}
                                    onChange={(event) => form.setData('requested_out_at', event.target.value)}
                                />
                            </Field>
                        </div>
                        <Field
                            label="Alasan"
                            htmlFor="correction-reason"
                            required
                            error={form.errors.reason}
                            hint="Minimal 10 karakter. Jelaskan penyebab dan bukti jika ada."
                        >
                            <Textarea
                                id="correction-reason"
                                value={form.data.reason}
                                onChange={(event) => form.setData('reason', event.target.value)}
                                minLength={10}
                                required
                                placeholder="Contoh: mesin absen tidak terbaca saat masuk, sudah konfirmasi ke atasan."
                            />
                        </Field>
                        <Field
                            label="Lampiran (opsional)"
                            htmlFor="correction-attachment"
                            error={form.errors.attachment}
                            hint="Foto, tangkapan layar, atau PDF maksimal 4 MB."
                        >
                            <input
                                id="correction-attachment"
                                type="file"
                                accept="image/jpeg,image/png,application/pdf"
                                className="bg-card file:bg-muted block w-full rounded-lg border p-2 text-sm"
                                onChange={(event) => form.setData('attachment', event.target.files?.[0] ?? null)}
                            />
                        </Field>
                        {form.progress && <p className="text-muted-foreground text-[11px]">Mengunggah {form.progress.percentage}%</p>}
                        <InlineAlert tone="info">
                            Pengajuan akan diteruskan ke atasan atau HR. Anda akan menerima notifikasi saat diproses.
                        </InlineAlert>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Mengirim...' : 'Kirim pengajuan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ActionDialog
                open={decision !== null}
                onOpenChange={(value) => !value && setDecision(null)}
                title={decision?.mode === 'approve' ? 'Setujui koreksi' : 'Tolak koreksi'}
                description={
                    decision
                        ? `${decision.correction.type_label} · ${formatWorkDate(decision.correction.work_date)} · ${decision.correction.employee?.name ?? 'Karyawan'}`
                        : undefined
                }
                confirmLabel={decision?.mode === 'approve' ? 'Setujui' : 'Tolak'}
                tone={decision?.mode === 'approve' ? 'primary' : 'danger'}
                processing={decisionProcessing}
                requireReason={decision?.mode === 'reject'}
                reasonLabel={decision?.mode === 'approve' ? 'Catatan persetujuan (opsional)' : 'Alasan penolakan'}
                reasonPlaceholder={decision?.mode === 'approve' ? 'Catatan untuk karyawan' : 'Jelaskan alasan penolakan secara jelas'}
                minLength={decision?.mode === 'reject' ? 10 : 0}
                onSubmit={submitDecision}
            />
        </AppLayout>
    );
}
