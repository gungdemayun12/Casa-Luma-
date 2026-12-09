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
import { dayTypeLabel, formatMinutes, formatWorkDate, requestMeta } from '@/lib/hadir';
import { Paginator } from '@/types';
import { confirmAction } from '@/utils/swal';
import { Head, router, useForm } from '@inertiajs/react';
import { Activity, Clock3, Hourglass, Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface OvertimeRequest {
    id: number;
    work_date: string;
    planned_minutes: number;
    approved_minutes: number | null;
    day_type: string;
    day_type_label: string;
    reason: string;
    status: string;
    status_label: string;
    employee: { id: number; name: string; employee_code: string; department: { id: number; name: string } | null } | null;
    approver: { id: number; name: string } | null;
    approved_at: string | null;
    rejection_note: string | null;
    can_approve: boolean;
    can_cancel: boolean;
}

interface Props {
    requests: Paginator<OvertimeRequest>;
    filters: { status: string; search: string; from: string; to: string };
    dayTypes: { value: string; label: string }[];
    canRequest: boolean;
    summary: { pending: number; approved_minutes: number };
}

export default function Overtime({ requests, filters, dayTypes, canRequest, summary }: Props) {
    const [open, setOpen] = useState(false);
    const [decision, setDecision] = useState<{ mode: 'approve' | 'reject'; request: OvertimeRequest } | null>(null);
    const [approvedMinutes, setApprovedMinutes] = useState('');
    const [processing, setProcessing] = useState(false);

    const form = useForm({
        work_date: new Date().toISOString().slice(0, 10),
        planned_minutes: '60',
        day_type: 'workday',
        reason: '',
    });

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const params: Record<string, string> = {};
        data.forEach((value, key) => {
            const text = String(value);
            if (text) params[key] = text;
        });
        router.get('/overtime', params, { preserveState: true, preserveScroll: true });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/overtime', {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    const askDecision = (mode: 'approve' | 'reject', request: OvertimeRequest) => {
        setDecision({ mode, request });
        setApprovedMinutes(String(request.planned_minutes));
    };

    const submitDecision = (note: string) => {
        if (!decision) return;
        setProcessing(true);
        const payload = decision.mode === 'approve' ? { approved_minutes: Number(approvedMinutes), note } : { rejection_note: note };
        router.post(`/overtime/${decision.request.id}/${decision.mode}`, payload, {
            preserveScroll: true,
            onSuccess: () => setDecision(null),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Lembur', href: '/overtime' }]}>
            <Head title="Lembur" />
            <PageShell>
                <PageHeader
                    eyebrow="Pengajuan"
                    title="Lembur"
                    description="Ajukan dan setujui lembur dengan durasi yang terukur. Menit disetujui tidak boleh melebihi pengajuan."
                    actions={
                        canRequest && (
                            <Button className="min-h-11" onClick={() => setOpen(true)}>
                                <Plus /> Ajukan lembur
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Menunggu keputusan"
                        value={summary.pending}
                        icon={Hourglass}
                        tone={summary.pending > 0 ? 'warning' : 'neutral'}
                        hint="Seluruh cakupan Anda"
                    />
                    <StatCard
                        label="Lembur disetujui"
                        value={formatMinutes(summary.approved_minutes)}
                        icon={Activity}
                        tone="success"
                        hint="Pada rentang filter"
                    />
                    <StatCard label="Total pengajuan" value={requests.total} icon={Clock3} hint="Sesuai filter status" />
                </div>

                <FilterBar onSubmit={applyFilters} onReset={() => router.get('/overtime', {}, { preserveState: true })}>
                    <FilterField label="Cari karyawan" htmlFor="overtime-search" className="sm:max-w-[240px]">
                        <TextInput id="overtime-search" name="search" defaultValue={filters.search} placeholder="Nama atau kode karyawan" />
                    </FilterField>
                    <FilterField label="Status" htmlFor="overtime-status">
                        <NativeSelect id="overtime-status" name="status" defaultValue={filters.status}>
                            <option value="">Semua status</option>
                            <option value="pending">Menunggu</option>
                            <option value="approved">Disetujui</option>
                            <option value="rejected">Ditolak</option>
                            <option value="cancelled">Dibatalkan</option>
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Dari" htmlFor="overtime-from">
                        <TextInput id="overtime-from" type="date" name="from" defaultValue={filters.from} />
                    </FilterField>
                    <FilterField label="Sampai" htmlFor="overtime-to">
                        <TextInput id="overtime-to" type="date" name="to" defaultValue={filters.to} />
                    </FilterField>
                </FilterBar>

                <SectionCard title={`${requests.total.toLocaleString('id-ID')} pengajuan lembur`} bleed>
                    {requests.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Activity}
                                title="Tidak ada pengajuan lembur"
                                description={
                                    canRequest
                                        ? 'Ajukan lembur sebelum atau sesudah bekerja dengan alasan yang jelas.'
                                        : 'Pengajuan lembur tim akan tampil di sini.'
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
                                            <p className="text-[13px] font-medium">
                                                {formatWorkDate(request.work_date, {
                                                    weekday: 'long',
                                                    day: 'numeric',
                                                    month: 'long',
                                                    year: 'numeric',
                                                })}{' '}
                                                · {dayTypeLabel(request.day_type)}
                                            </p>
                                            <p className="text-muted-foreground text-[12px]">{request.reason}</p>
                                            <p className="mono text-muted-foreground tabular text-[11px]">
                                                Diajukan {formatMinutes(request.planned_minutes)}
                                                {request.approved_minutes != null ? ` · Disetujui ${formatMinutes(request.approved_minutes)}` : ''}
                                            </p>
                                            {request.approver && (
                                                <p className="text-muted-foreground text-[11px]">Diproses {request.approver.name}</p>
                                            )}
                                            {request.rejection_note && (
                                                <p className="text-danger text-[11px]">Alasan ditolak: {request.rejection_note}</p>
                                            )}
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            {request.can_cancel && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={async () => {
                                                        const res = await confirmAction(
                                                            'Batalkan Pengajuan',
                                                            'Batalkan pengajuan lembur ini?',
                                                            'Ya, batalkan',
                                                        );
                                                        if (res.isConfirmed) {
                                                            router.post(`/overtime/${request.id}/cancel`, {}, { preserveScroll: true });
                                                        }
                                                    }}
                                                >
                                                    Batalkan
                                                </Button>
                                            )}
                                            {request.can_approve && (
                                                <>
                                                    <Button size="sm" onClick={() => askDecision('approve', request)}>
                                                        Setujui
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="text-danger"
                                                        onClick={() => askDecision('reject', request)}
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
                        <DialogTitle>Ajukan lembur</DialogTitle>
                        <DialogDescription>Satu tanggal hanya boleh memiliki satu pengajuan lembur aktif.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Tanggal" htmlFor="overtime-date" required error={form.errors.work_date}>
                                <TextInput
                                    id="overtime-date"
                                    type="date"
                                    value={form.data.work_date}
                                    onChange={(event) => form.setData('work_date', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field
                                label="Durasi (menit)"
                                htmlFor="overtime-minutes"
                                required
                                error={form.errors.planned_minutes}
                                hint="30–720 menit."
                            >
                                <TextInput
                                    id="overtime-minutes"
                                    type="number"
                                    min={30}
                                    max={720}
                                    step={15}
                                    value={form.data.planned_minutes}
                                    onChange={(event) => form.setData('planned_minutes', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Jenis hari" htmlFor="overtime-day-type" required error={form.errors.day_type} className="sm:col-span-2">
                                <NativeSelect
                                    id="overtime-day-type"
                                    value={form.data.day_type}
                                    onChange={(event) => form.setData('day_type', event.target.value)}
                                >
                                    {dayTypes.map((type) => (
                                        <option key={type.value} value={type.value}>
                                            {type.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </div>
                        <Field label="Alasan" htmlFor="overtime-reason" required error={form.errors.reason} hint="Minimal 10 karakter.">
                            <Textarea
                                id="overtime-reason"
                                value={form.data.reason}
                                onChange={(event) => form.setData('reason', event.target.value)}
                                minLength={10}
                                required
                                placeholder="Contoh: penyelesaian stock opname bulanan."
                            />
                        </Field>
                        <InlineAlert tone="info">Faktor pengali upah ditentukan oleh jenis hari dan pengaturan payroll.</InlineAlert>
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
                title={decision?.mode === 'approve' ? 'Setujui lembur' : 'Tolak lembur'}
                description={
                    decision
                        ? `${decision.request.employee?.name ?? 'Karyawan'} · ${formatWorkDate(decision.request.work_date)} · diajukan ${formatMinutes(decision.request.planned_minutes)}`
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
            >
                {decision?.mode === 'approve' && (
                    <Field label="Menit disetujui" htmlFor="approved-minutes" required hint={`Maksimal ${decision.request.planned_minutes} menit.`}>
                        <TextInput
                            id="approved-minutes"
                            type="number"
                            min={30}
                            max={decision.request.planned_minutes}
                            step={15}
                            value={approvedMinutes}
                            onChange={(event) => setApprovedMinutes(event.target.value)}
                        />
                    </Field>
                )}
            </ActionDialog>
        </AppLayout>
    );
}
