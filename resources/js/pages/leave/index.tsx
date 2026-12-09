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
import { formatWorkDate, requestMeta } from '@/lib/hadir';
import { Paginator } from '@/types';
import { confirmAction } from '@/utils/swal';
import { Head, router, useForm } from '@inertiajs/react';
import { CalendarDays, CalendarRange, FileText, Plus, TreePalm } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface LeaveType {
    id: number;
    name: string;
    requires_attachment: boolean;
    is_paid: boolean;
    color: string;
}

interface LeaveRequest {
    id: number;
    start_date: string;
    end_date: string;
    days: number;
    reason: string;
    status: string;
    status_label: string;
    leave_type: LeaveType | null;
    employee: { id: number; name: string; employee_code: string; department: { id: number; name: string } | null } | null;
    approver: { id: number; name: string } | null;
    approved_at: string | null;
    rejection_note: string | null;
    attachment_url: string | null;
    can_approve: boolean;
    can_cancel: boolean;
}

interface Props {
    requests: Paginator<LeaveRequest>;
    filters: { status: string; search: string; from: string; to: string };
    summary: { pending: number; approved_days_this_year: number };
    leaveTypes: LeaveType[];
    canRequest: boolean;
}

export default function Leave({ requests, filters, summary, leaveTypes, canRequest }: Props) {
    const [open, setOpen] = useState(false);
    const [decision, setDecision] = useState<{ mode: 'approve' | 'reject'; request: LeaveRequest } | null>(null);
    const [processing, setProcessing] = useState(false);

    const form = useForm({
        leave_type_id: String(leaveTypes[0]?.id ?? ''),
        start_date: '',
        end_date: '',
        reason: '',
        attachment: null as File | null,
    });

    const selectedType = leaveTypes.find((type) => String(type.id) === form.data.leave_type_id);
    const estimatedDays = useMemo(() => {
        if (!form.data.start_date || !form.data.end_date) return 0;
        const start = new Date(`${form.data.start_date}T12:00:00Z`);
        const end = new Date(`${form.data.end_date}T12:00:00Z`);
        if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) return 0;
        return Math.round((end.getTime() - start.getTime()) / 86_400_000) + 1;
    }, [form.data.start_date, form.data.end_date]);

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const params: Record<string, string> = {};
        data.forEach((value, key) => {
            const text = String(value);
            if (text) params[key] = text;
        });
        router.get('/leave', params, { preserveState: true, preserveScroll: true });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/leave', {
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
        setProcessing(true);
        const endpoint = decision.mode === 'approve' ? 'approve' : 'reject';
        router.post(`/leave/${decision.request.id}/${endpoint}`, decision.mode === 'approve' ? { note } : { rejection_note: note }, {
            preserveScroll: true,
            onSuccess: () => setDecision(null),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Cuti', href: '/leave' }]}>
            <Head title="Cuti" />
            <PageShell>
                <PageHeader
                    eyebrow="Pengajuan"
                    title="Cuti & izin"
                    description="Kelola pengajuan cuti, lampiran pendukung, dan persetujuan atasan. Cuti disetujui memperbarui status absensi."
                    actions={
                        canRequest && (
                            <Button className="min-h-11" onClick={() => setOpen(true)}>
                                <Plus /> Ajukan cuti
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Menunggu keputusan"
                        value={summary.pending}
                        icon={CalendarDays}
                        tone={summary.pending > 0 ? 'warning' : 'neutral'}
                        hint="Seluruh cakupan Anda"
                    />
                    <StatCard
                        label="Cuti disetujui tahun ini"
                        value={`${summary.approved_days_this_year} hari`}
                        icon={TreePalm}
                        tone="success"
                        hint="Akumulasi hari"
                    />
                    <StatCard label="Jenis cuti aktif" value={leaveTypes.length} icon={CalendarRange} tone="info" hint="Tersedia untuk diajukan" />
                </div>

                <FilterBar onSubmit={applyFilters} onReset={() => router.get('/leave', {}, { preserveState: true })}>
                    <FilterField label="Cari karyawan" htmlFor="leave-search" className="sm:max-w-[240px]">
                        <TextInput id="leave-search" name="search" defaultValue={filters.search} placeholder="Nama atau kode karyawan" />
                    </FilterField>
                    <FilterField label="Status" htmlFor="leave-status">
                        <NativeSelect id="leave-status" name="status" defaultValue={filters.status}>
                            <option value="">Semua status</option>
                            <option value="pending">Menunggu</option>
                            <option value="approved">Disetujui</option>
                            <option value="rejected">Ditolak</option>
                            <option value="cancelled">Dibatalkan</option>
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Dari" htmlFor="leave-from">
                        <TextInput id="leave-from" type="date" name="from" defaultValue={filters.from} />
                    </FilterField>
                    <FilterField label="Sampai" htmlFor="leave-to">
                        <TextInput id="leave-to" type="date" name="to" defaultValue={filters.to} />
                    </FilterField>
                </FilterBar>

                <SectionCard title={`${requests.total.toLocaleString('id-ID')} pengajuan cuti`} bleed>
                    {requests.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={TreePalm}
                                title="Tidak ada pengajuan cuti"
                                description={
                                    canRequest
                                        ? 'Ajukan cuti dengan memilih jenis, rentang tanggal, dan alasan.'
                                        : 'Pengajuan cuti tim akan tampil di sini.'
                                }
                            />
                        </div>
                    ) : (
                        <ul className="divide-y">
                            {requests.data.map((request) => (
                                <li key={request.id} className="p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <PersonCell
                                                    name={request.employee?.name ?? 'Karyawan'}
                                                    detail={request.employee?.employee_code}
                                                    avatar={false}
                                                />
                                                <StatusBadge meta={requestMeta(request.status)} />
                                            </div>
                                            <p className="flex flex-wrap items-center gap-2 text-[13px] font-medium">
                                                <span
                                                    className="size-2 rounded-full"
                                                    style={{ backgroundColor: request.leave_type?.color ?? '#64748b' }}
                                                    aria-hidden
                                                />
                                                {request.leave_type?.name ?? 'Cuti'} ·{' '}
                                                {formatWorkDate(request.start_date, { day: 'numeric', month: 'short' })} –{' '}
                                                {formatWorkDate(request.end_date, { day: 'numeric', month: 'short', year: 'numeric' })}
                                                <span className="mono text-muted-foreground tabular text-[11px]">{request.days} hari</span>
                                            </p>
                                            <p className="text-muted-foreground text-[12px]">{request.reason}</p>
                                            {request.approver && (
                                                <p className="text-muted-foreground text-[11px]">
                                                    Diproses {request.approver.name}
                                                    {request.approved_at ? ` · ${formatWorkDate(request.approved_at.slice(0, 10))}` : ''}
                                                </p>
                                            )}
                                            {request.rejection_note && (
                                                <p className="text-danger text-[11px]">Alasan ditolak: {request.rejection_note}</p>
                                            )}
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            {request.attachment_url && (
                                                <Button size="sm" variant="outline" asChild>
                                                    <a href={request.attachment_url} target="_blank" rel="noreferrer">
                                                        <FileText /> Lampiran
                                                    </a>
                                                </Button>
                                            )}
                                            {request.can_cancel && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={async () => {
                                                        const res = await confirmAction(
                                                            'Batalkan Pengajuan',
                                                            'Batalkan pengajuan cuti ini?',
                                                            'Ya, batalkan',
                                                        );
                                                        if (res.isConfirmed) {
                                                            router.post(`/leave/${request.id}/cancel`, {}, { preserveScroll: true });
                                                        }
                                                    }}
                                                >
                                                    Batalkan
                                                </Button>
                                            )}
                                            {request.can_approve && (
                                                <>
                                                    <Button size="sm" onClick={() => setDecision({ mode: 'approve', request })}>
                                                        Setujui
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="text-danger"
                                                        onClick={() => setDecision({ mode: 'reject', request })}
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
                    <Pagination paginator={requests} label="pengajuan" />
                </SectionCard>
            </PageShell>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Ajukan cuti</DialogTitle>
                        <DialogDescription>Pastikan rentang tanggal tidak beririsan dengan pengajuan aktif lain.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Jenis cuti" htmlFor="leave-type" required error={form.errors.leave_type_id} className="sm:col-span-2">
                                <NativeSelect
                                    id="leave-type"
                                    value={form.data.leave_type_id}
                                    onChange={(event) => form.setData('leave_type_id', event.target.value)}
                                    required
                                >
                                    <option value="">Pilih jenis</option>
                                    {leaveTypes.map((type) => (
                                        <option key={type.id} value={type.id}>
                                            {type.name} · {type.is_paid ? 'dibayar' : 'tidak dibayar'}
                                            {type.requires_attachment ? ' · wajib lampiran' : ''}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field label="Mulai" htmlFor="leave-start" required error={form.errors.start_date}>
                                <TextInput
                                    id="leave-start"
                                    type="date"
                                    value={form.data.start_date}
                                    min={new Date().toISOString().slice(0, 10)}
                                    onChange={(event) => form.setData('start_date', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Selesai" htmlFor="leave-end" required error={form.errors.end_date}>
                                <TextInput
                                    id="leave-end"
                                    type="date"
                                    value={form.data.end_date}
                                    min={form.data.start_date || new Date().toISOString().slice(0, 10)}
                                    onChange={(event) => form.setData('end_date', event.target.value)}
                                    required
                                />
                            </Field>
                        </div>
                        {estimatedDays > 0 && (
                            <p className="text-muted-foreground text-[12px]">
                                Estimasi <span className="mono text-foreground font-semibold">{estimatedDays} hari</span> kalender. Maksimal 60 hari
                                per pengajuan.
                            </p>
                        )}
                        <Field label="Alasan" htmlFor="leave-reason" required error={form.errors.reason} hint="Minimal 10 karakter.">
                            <Textarea
                                id="leave-reason"
                                value={form.data.reason}
                                onChange={(event) => form.setData('reason', event.target.value)}
                                minLength={10}
                                required
                                placeholder="Jelaskan keperluan cuti secara singkat."
                            />
                        </Field>
                        <Field
                            label={selectedType?.requires_attachment ? 'Lampiran (wajib)' : 'Lampiran (opsional)'}
                            htmlFor="leave-attachment"
                            error={form.errors.attachment}
                            hint="Foto, tangkapan layar, atau PDF maksimal 4 MB."
                        >
                            <input
                                id="leave-attachment"
                                type="file"
                                accept="image/jpeg,image/png,application/pdf"
                                className="bg-card file:bg-muted block w-full rounded-lg border p-2 text-sm"
                                onChange={(event) => form.setData('attachment', event.target.files?.[0] ?? null)}
                                required={selectedType?.requires_attachment}
                            />
                        </Field>
                        {form.progress && <p className="text-muted-foreground text-[11px]">Mengunggah {form.progress.percentage}%</p>}
                        <InlineAlert tone="info">Persetujuan akan memperbarui status absensi pada tanggal cuti dan mengirim notifikasi.</InlineAlert>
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
                title={decision?.mode === 'approve' ? 'Setujui cuti' : 'Tolak cuti'}
                description={
                    decision
                        ? `${decision.request.employee?.name ?? 'Karyawan'} · ${formatWorkDate(decision.request.start_date)} – ${formatWorkDate(decision.request.end_date)} (${decision.request.days} hari)`
                        : undefined
                }
                confirmLabel={decision?.mode === 'approve' ? 'Setujui' : 'Tolak'}
                tone={decision?.mode === 'approve' ? 'primary' : 'danger'}
                processing={processing}
                requireReason={decision?.mode === 'reject'}
                reasonLabel={decision?.mode === 'approve' ? 'Catatan persetujuan (opsional)' : 'Alasan penolakan'}
                reasonPlaceholder={decision?.mode === 'approve' ? 'Catatan untuk karyawan' : 'Jelaskan alasan penolakan secara jelas'}
                minLength={decision?.mode === 'reject' ? 10 : 0}
                onSubmit={submitDecision}
            />
        </AppLayout>
    );
}
