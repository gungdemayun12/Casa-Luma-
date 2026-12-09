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
import { formatWorkDate, swapMeta } from '@/lib/hadir';
import { confirmAction } from '@/utils/swal';
import { Paginator } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowLeftRight, Check, Plus, Repeat2, X } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface ShiftRef {
    id: number;
    name: string;
    color: string;
}

interface ScheduleRef {
    id: number;
    work_date: string;
    shift: ShiftRef | null;
    start_time: string;
    end_time: string;
}

interface AvailableSchedule extends ScheduleRef {
    employee: { id: number; name: string; employee_code: string } | null;
}

interface Swap {
    id: number;
    status: string;
    reason: string;
    requester: { id: number; name: string; employee_code: string } | null;
    partner: { id: number; name: string; employee_code: string } | null;
    requester_schedule: ScheduleRef | null;
    partner_schedule: ScheduleRef | null;
    partner_accepted_at: string | null;
    approver: { id: number; name: string } | null;
    approved_at: string | null;
    rejection_note: string | null;
    can_accept: boolean;
    can_approve: boolean;
    can_reject: boolean;
    can_cancel: boolean;
}

interface Props {
    swaps: Paginator<Swap>;
    filter: { status: string; search: string };
    statuses: string[];
    canRequest: boolean;
    mySchedules: ScheduleRef[];
    myDraftCount: number;
    draftPartnersByDate: Record<string, number>;
    availableSchedules: AvailableSchedule[];
}

export default function ShiftSwaps({
    swaps,
    filter,
    statuses,
    canRequest,
    mySchedules,
    myDraftCount,
    draftPartnersByDate,
    availableSchedules,
}: Props) {
    const [open, setOpen] = useState(false);
    const [rejecting, setRejecting] = useState<Swap | null>(null);
    const [processing, setProcessing] = useState(false);

    const form = useForm({
        requester_schedule_id: '',
        partner_schedule_id: '',
        reason: '',
    });

    const chosen = mySchedules.find((schedule) => String(schedule.id) === form.data.requester_schedule_id);
    const partners = useMemo(
        () => (chosen ? availableSchedules.filter((schedule) => schedule.work_date === chosen.work_date) : []),
        [availableSchedules, chosen],
    );
    const draftPartners = chosen ? (draftPartnersByDate[chosen.work_date] ?? 0) : 0;

    const applyFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const status = String(data.get('status') ?? '');
        router.get('/shift-swaps', status ? { status } : {}, { preserveState: true, preserveScroll: true });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/shift-swaps', {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    const act = async (swap: Swap, action: 'accept' | 'approve' | 'cancel') => {
        const labels = {
            accept: 'Terima permintaan tukar shift ini?',
            approve: 'Setujui tukar shift ini?',
            cancel: 'Batalkan permintaan tukar shift ini?',
        };
        const res = await confirmAction('Konfirmasi Tukar Shift', labels[action], 'Ya, lanjutkan');
        if (!res.isConfirmed) return;
        router.post(`/shift-swaps/${swap.id}/${action}`, {}, { preserveScroll: true });
    };

    const submitReject = (note: string) => {
        if (!rejecting) return;
        setProcessing(true);
        router.post(
            `/shift-swaps/${rejecting.id}/reject`,
            { rejection_note: note },
            { preserveScroll: true, onSuccess: () => setRejecting(null), onFinish: () => setProcessing(false) },
        );
    };

    const pending = swaps.data.filter((swap) => swap.status.startsWith('pending')).length;

    return (
        <AppLayout breadcrumbs={[{ title: 'Tukar shift', href: '/shift-swaps' }]}>
            <Head title="Tukar shift" />
            <PageShell>
                <PageHeader
                    eyebrow="Pengajuan"
                    title="Tukar shift"
                    description="Tukar jadwal dengan rekan pada tanggal yang sama. Perubahan berlaku setelah rekan menerima dan HR menyetujui."
                    actions={
                        canRequest && (
                            <Button className="min-h-11" onClick={() => setOpen(true)}>
                                <Plus /> Ajukan tukar
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Menunggu proses"
                        value={pending}
                        icon={ArrowLeftRight}
                        tone={pending > 0 ? 'warning' : 'neutral'}
                        hint="Pada halaman ini"
                    />
                    <StatCard label="Jadwal saya" value={mySchedules.length} icon={Repeat2} tone="info" hint="Terbit, 14 hari ke depan" />
                    <StatCard
                        label="Jadwal rekan tersedia"
                        value={availableSchedules.length}
                        icon={ArrowLeftRight}
                        hint="Terbit dan dapat dipilih"
                    />
                </div>

                <FilterBar onSubmit={applyFilter} onReset={() => router.get('/shift-swaps', {}, { preserveState: true })}>
                    <FilterField label="Cari karyawan" htmlFor="swap-search" className="sm:max-w-[240px]">
                        <TextInput id="swap-search" name="search" defaultValue={filter.search} placeholder="Nama atau kode karyawan" />
                    </FilterField>
                    <FilterField label="Status" htmlFor="swap-status">
                        <NativeSelect id="swap-status" name="status" defaultValue={filter.status}>
                            <option value="">Semua status</option>
                            {statuses.map((status) => (
                                <option key={status} value={status}>
                                    {swapMeta(status).label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                </FilterBar>

                <SectionCard title={`${swaps.total.toLocaleString('id-ID')} pengajuan tukar`} bleed>
                    {swaps.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Repeat2}
                                title="Tidak ada pengajuan tukar shift"
                                description={
                                    canRequest
                                        ? 'Pilih jadwal Anda yang sudah terbit dan jadwal rekan pada tanggal yang sama.'
                                        : 'Pengajuan tukar shift tim akan tampil di sini.'
                                }
                            />
                        </div>
                    ) : (
                        <ul className="divide-y">
                            {swaps.data.map((swap) => (
                                <li key={swap.id} className="p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 space-y-2">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <StatusBadge meta={swapMeta(swap.status)} />
                                                <span className="text-muted-foreground text-[11px]">#{swap.id}</span>
                                            </div>
                                            <div className="grid gap-2 sm:grid-cols-[1fr_auto_1fr] sm:items-center">
                                                <div className="surface-flat px-3 py-2">
                                                    <PersonCell
                                                        name={swap.requester?.name ?? 'Pengaju'}
                                                        detail={swap.requester?.employee_code}
                                                        avatar={false}
                                                    />
                                                    <p className="mono tabular mt-1 text-[11px]">
                                                        {swap.requester_schedule
                                                            ? `${formatWorkDate(swap.requester_schedule.work_date)} · ${swap.requester_schedule.start_time}–${swap.requester_schedule.end_time}`
                                                            : '—'}
                                                    </p>
                                                    <p className="text-muted-foreground text-[11px]">
                                                        {swap.requester_schedule?.shift?.name ?? 'Tanpa shift'}
                                                    </p>
                                                </div>
                                                <ArrowLeftRight className="text-muted-foreground mx-auto size-4" aria-hidden />
                                                <div className="surface-flat px-3 py-2">
                                                    <PersonCell
                                                        name={swap.partner?.name ?? 'Rekan'}
                                                        detail={swap.partner?.employee_code}
                                                        avatar={false}
                                                    />
                                                    <p className="mono tabular mt-1 text-[11px]">
                                                        {swap.partner_schedule
                                                            ? `${formatWorkDate(swap.partner_schedule.work_date)} · ${swap.partner_schedule.start_time}–${swap.partner_schedule.end_time}`
                                                            : '—'}
                                                    </p>
                                                    <p className="text-muted-foreground text-[11px]">
                                                        {swap.partner_schedule?.shift?.name ?? 'Tanpa shift'}
                                                    </p>
                                                </div>
                                            </div>
                                            <p className="text-muted-foreground text-[12px]">{swap.reason}</p>
                                            {swap.approver && <p className="text-muted-foreground text-[11px]">Disetujui {swap.approver.name}</p>}
                                            {swap.rejection_note && <p className="text-danger text-[11px]">Alasan ditolak: {swap.rejection_note}</p>}
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            {swap.can_accept && (
                                                <Button size="sm" onClick={() => act(swap, 'accept')}>
                                                    <Check /> Terima
                                                </Button>
                                            )}
                                            {swap.can_approve && (
                                                <Button size="sm" onClick={() => act(swap, 'approve')}>
                                                    <Check /> Setujui
                                                </Button>
                                            )}
                                            {swap.can_reject && (
                                                <Button size="sm" variant="outline" className="text-danger" onClick={() => setRejecting(swap)}>
                                                    <X /> Tolak
                                                </Button>
                                            )}
                                            {swap.can_cancel && (
                                                <Button size="sm" variant="ghost" onClick={() => act(swap, 'cancel')}>
                                                    Batalkan
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination paginator={swaps} label="pengajuan" />
                </SectionCard>
            </PageShell>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Ajukan tukar shift</DialogTitle>
                        <DialogDescription>
                            Menukar jadwal Anda dengan jadwal rekan pada tanggal yang sama. Jam kerja Anda tidak berubah permanen — hanya jadwal
                            pada tanggal tersebut yang bertukar. Kedua jadwal harus sudah terbit.
                        </DialogDescription>
                    </DialogHeader>
                    {mySchedules.length === 0 ? (
                        <InlineAlert tone="info">
                            {myDraftCount > 0
                                ? `Anda memiliki ${myDraftCount} jadwal draf dalam 14 hari ke depan, tetapi belum diterbitkan. Minta HR/admin menerbitkan jadwal sebelum mengajukan tukar shift.`
                                : 'Belum ada jadwal terbit Anda dalam 14 hari ke depan. Tukar shift memerlukan jadwal yang sudah diterbitkan.'}
                        </InlineAlert>
                    ) : (
                        <form onSubmit={submit} className="space-y-4">
                            <Field label="Jadwal saya" htmlFor="swap-mine" required error={form.errors.requester_schedule_id}>
                                <NativeSelect
                                    id="swap-mine"
                                    value={form.data.requester_schedule_id}
                                    onChange={(event) => {
                                        form.setData('requester_schedule_id', event.target.value);
                                        form.setData('partner_schedule_id', '');
                                    }}
                                    required
                                >
                                    <option value="">Pilih jadwal</option>
                                    {mySchedules.map((schedule) => (
                                        <option key={schedule.id} value={schedule.id}>
                                            {formatWorkDate(schedule.work_date, { weekday: 'short', day: 'numeric', month: 'short' })} ·{' '}
                                            {schedule.shift?.name ?? 'Shift'} {schedule.start_time}–{schedule.end_time}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field
                                label="Jadwal rekan"
                                htmlFor="swap-partner"
                                required
                                error={form.errors.partner_schedule_id}
                                hint={
                                    chosen
                                        ? `${partners.length} rekan dengan jadwal terbit pada tanggal yang sama.`
                                        : 'Pilih jadwal Anda terlebih dahulu.'
                                }
                            >
                                <NativeSelect
                                    id="swap-partner"
                                    value={form.data.partner_schedule_id}
                                    onChange={(event) => form.setData('partner_schedule_id', event.target.value)}
                                    disabled={!chosen}
                                    required
                                >
                                    <option value="">Pilih jadwal rekan</option>
                                    {partners.map((schedule) => (
                                        <option key={schedule.id} value={schedule.id}>
                                            {schedule.employee?.name} · {schedule.shift?.name ?? 'Shift'} {schedule.start_time}–{schedule.end_time}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            {chosen && partners.length === 0 && (
                                <InlineAlert tone="warning">
                                    {draftPartners > 0
                                        ? `Tidak ada jadwal rekan yang sudah terbit pada tanggal ini. ${draftPartners} jadwal rekan masih draf dan belum bisa ditukar.`
                                        : 'Tidak ada jadwal rekan pada tanggal ini. Pilih tanggal lain.'}
                                </InlineAlert>
                            )}
                            <Field label="Alasan" htmlFor="swap-reason" required error={form.errors.reason} hint="Minimal 10 karakter.">
                                <Textarea
                                    id="swap-reason"
                                    value={form.data.reason}
                                    onChange={(event) => form.setData('reason', event.target.value)}
                                    minLength={10}
                                    required
                                    placeholder="Contoh: ada urusan keluarga pada shift pagi."
                                />
                            </Field>
                            <DialogFooter className="gap-2">
                                <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                                    Batal
                                </Button>
                                <Button type="submit" disabled={form.processing || partners.length === 0}>
                                    {form.processing ? 'Mengirim...' : 'Kirim permintaan'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            <ActionDialog
                open={rejecting !== null}
                onOpenChange={(value) => !value && setRejecting(null)}
                title="Tolak tukar shift"
                description={rejecting ? `${rejecting.requester?.name} ↔ ${rejecting.partner?.name}` : undefined}
                confirmLabel="Tolak"
                tone="danger"
                processing={processing}
                requireReason
                reasonLabel="Alasan penolakan"
                reasonPlaceholder="Jelaskan alasan penolakan secara jelas"
                minLength={10}
                onSubmit={submitReject}
            />
        </AppLayout>
    );
}
