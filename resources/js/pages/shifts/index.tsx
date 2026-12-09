import { EmptyState } from '@/components/hadir/empty-state';
import { Field, InlineAlert, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { formatMinutes } from '@/lib/hadir';
import { confirmAction } from '@/utils/swal';
import { Head, useForm } from '@inertiajs/react';
import { AlarmClock, Moon, Pencil, Plus, Timer, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Shift {
    id: number;
    name: string;
    start_time: string;
    end_time: string;
    crosses_midnight: boolean;
    break_minutes: number;
    late_tolerance_minutes: number;
    early_leave_tolerance_minutes: number;
    overtime_tolerance_minutes: number;
    color: string;
    is_active: boolean;
    duration_minutes: number;
    schedules_count: number;
}

interface ShiftForm {
    [key: string]: string | boolean;
    name: string;
    start_time: string;
    end_time: string;
    break_minutes: string;
    late_tolerance_minutes: string;
    early_leave_tolerance_minutes: string;
    overtime_tolerance_minutes: string;
    color: string;
    is_active: boolean;
}

function crossesMidnight(start: string, end: string): boolean {
    if (!start || !end) return false;
    return end <= start;
}

export default function Shifts({ shifts, canManage }: { shifts: Shift[]; canManage: boolean }) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Shift | null>(null);

    const form = useForm<ShiftForm>({
        name: '',
        start_time: '08:00',
        end_time: '17:00',
        break_minutes: '60',
        late_tolerance_minutes: '10',
        early_leave_tolerance_minutes: '10',
        overtime_tolerance_minutes: '15',
        color: '#4f7a68',
        is_active: true,
    });

    const openForm = (shift?: Shift) => {
        setEditing(shift ?? null);
        form.setData({
            name: shift?.name ?? '',
            start_time: shift?.start_time?.slice(0, 5) ?? '08:00',
            end_time: shift?.end_time?.slice(0, 5) ?? '17:00',
            break_minutes: String(shift?.break_minutes ?? 60),
            late_tolerance_minutes: String(shift?.late_tolerance_minutes ?? 10),
            early_leave_tolerance_minutes: String(shift?.early_leave_tolerance_minutes ?? 10),
            overtime_tolerance_minutes: String(shift?.overtime_tolerance_minutes ?? 15),
            color: shift?.color ?? '#4f7a68',
            is_active: shift?.is_active ?? true,
        });
        form.clearErrors();
        setOpen(true);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setOpen(false) };
        if (editing) form.put(`/shifts/${editing.id}`, options);
        else form.post('/shifts', options);
    };

    const remove = async (shift: Shift) => {
        const res = await confirmAction('Konfirmasi Hapus Shift', `Hapus atau nonaktifkan shift ${shift.name}?`, 'Ya, hapus');
        if (res.isConfirmed) {
            form.delete(`/shifts/${shift.id}`, { preserveScroll: true });
        }
    };

    const active = shifts.filter((shift) => shift.is_active).length;
    const midnight = shifts.filter((shift) => shift.crosses_midnight).length;

    return (
        <AppLayout breadcrumbs={[{ title: 'Shift', href: '/shifts' }]}>
            <Head title="Shift" />
            <PageShell>
                <PageHeader
                    eyebrow="Organisasi"
                    title="Shift kerja"
                    description="Shift menentukan jam masuk, jam pulang, toleransi keterlambatan, dan dasar perhitungan lembur."
                    actions={
                        canManage && (
                            <Button className="min-h-11" onClick={() => openForm()}>
                                <Plus /> Tambah shift
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard label="Total shift" value={shifts.length} icon={AlarmClock} hint="Seluruh pola jam kerja" />
                    <StatCard label="Shift aktif" value={active} icon={Timer} hint="Tersedia untuk penjadwalan" tone="success" />
                    <StatCard label="Melewati tengah malam" value={midnight} icon={Moon} hint="Shift malam" tone="info" />
                </div>

                {shifts.length === 0 ? (
                    <EmptyState
                        icon={AlarmClock}
                        title="Belum ada shift"
                        description="Buat shift pertama sebelum menyusun jadwal karyawan."
                        action={
                            canManage && (
                                <Button onClick={() => openForm()}>
                                    <Plus /> Tambah shift
                                </Button>
                            )
                        }
                    />
                ) : (
                    <div className="grid gap-4 xl:grid-cols-2">
                        {shifts.map((shift) => (
                            <SectionCard
                                key={shift.id}
                                title={shift.name}
                                description={`${shift.start_time} – ${shift.end_time}${shift.crosses_midnight ? ' · melewati tengah malam' : ''}`}
                                actions={
                                    <StatusBadge tone={shift.is_active ? 'success' : 'neutral'}>{shift.is_active ? 'Aktif' : 'Nonaktif'}</StatusBadge>
                                }
                            >
                                <div className="flex items-center gap-3">
                                    <span className="size-3 rounded-full" style={{ backgroundColor: shift.color }} aria-hidden />
                                    <p className="mono tabular text-2xl font-semibold">
                                        {shift.start_time} <span className="text-muted-foreground text-base">→</span> {shift.end_time}
                                    </p>
                                </div>
                                <div className="bg-muted mt-1 h-1.5 overflow-hidden rounded-full" aria-hidden>
                                    <div
                                        className="h-full rounded-full"
                                        style={{ backgroundColor: shift.color, width: `${Math.min(100, (shift.duration_minutes / 720) * 100)}%` }}
                                    />
                                </div>
                                <dl className="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 text-[12px] sm:grid-cols-4">
                                    <div>
                                        <dt className="text-muted-foreground">Durasi</dt>
                                        <dd className="mono tabular mt-0.5 font-semibold">{formatMinutes(shift.duration_minutes)}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Istirahat</dt>
                                        <dd className="mono tabular mt-0.5 font-semibold">{shift.break_minutes} m</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Toleransi telat</dt>
                                        <dd className="mono tabular mt-0.5 font-semibold">{shift.late_tolerance_minutes} m</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Jadwal terpakai</dt>
                                        <dd className="mono tabular mt-0.5 font-semibold">{shift.schedules_count}</dd>
                                    </div>
                                </dl>
                                <div className="text-muted-foreground mt-3 flex flex-wrap gap-x-4 gap-y-1 border-t pt-3 text-[11px]">
                                    <span>Pulang cepat: {shift.early_leave_tolerance_minutes} menit</span>
                                    <span>Lembur: {shift.overtime_tolerance_minutes} menit</span>
                                </div>
                                {canManage && (
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        <Button size="sm" variant="outline" onClick={() => openForm(shift)}>
                                            <Pencil /> Ubah shift
                                        </Button>
                                        <Button size="sm" variant="ghost" className="text-danger" onClick={() => remove(shift)}>
                                            <Trash2 /> {shift.schedules_count > 0 ? 'Nonaktifkan' : 'Hapus'}
                                        </Button>
                                    </div>
                                )}
                            </SectionCard>
                        ))}
                    </div>
                )}
            </PageShell>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{editing ? 'Ubah shift' : 'Tambah shift'}</DialogTitle>
                        <DialogDescription>Jam pulang yang lebih awal dari jam masuk dianggap shift melewati tengah malam.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Nama shift" htmlFor="shift-name" required error={form.errors.name} className="sm:col-span-2">
                                <TextInput
                                    id="shift-name"
                                    value={form.data.name}
                                    onChange={(event) => form.setData('name', event.target.value)}
                                    placeholder="Pagi"
                                    required
                                />
                            </Field>
                            <Field label="Jam masuk" htmlFor="shift-start" required error={form.errors.start_time}>
                                <TextInput
                                    id="shift-start"
                                    type="time"
                                    value={form.data.start_time}
                                    onChange={(event) => form.setData('start_time', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Jam pulang" htmlFor="shift-end" required error={form.errors.end_time}>
                                <TextInput
                                    id="shift-end"
                                    type="time"
                                    value={form.data.end_time}
                                    onChange={(event) => form.setData('end_time', event.target.value)}
                                    required
                                />
                            </Field>
                        </div>
                        {crossesMidnight(form.data.start_time, form.data.end_time) && (
                            <InlineAlert tone="info" title="Shift melewati tengah malam">
                                Jadwal pulang akan dihitung pada hari berikutnya.
                            </InlineAlert>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Istirahat (menit)" htmlFor="shift-break" required error={form.errors.break_minutes}>
                                <TextInput
                                    id="shift-break"
                                    type="number"
                                    min={0}
                                    max={240}
                                    value={form.data.break_minutes}
                                    onChange={(event) => form.setData('break_minutes', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Toleransi telat (menit)" htmlFor="shift-late" required error={form.errors.late_tolerance_minutes}>
                                <TextInput
                                    id="shift-late"
                                    type="number"
                                    min={0}
                                    max={120}
                                    value={form.data.late_tolerance_minutes}
                                    onChange={(event) => form.setData('late_tolerance_minutes', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field
                                label="Toleransi pulang cepat (menit)"
                                htmlFor="shift-early"
                                required
                                error={form.errors.early_leave_tolerance_minutes}
                            >
                                <TextInput
                                    id="shift-early"
                                    type="number"
                                    min={0}
                                    max={120}
                                    value={form.data.early_leave_tolerance_minutes}
                                    onChange={(event) => form.setData('early_leave_tolerance_minutes', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Toleransi lembur (menit)" htmlFor="shift-overtime" required error={form.errors.overtime_tolerance_minutes}>
                                <TextInput
                                    id="shift-overtime"
                                    type="number"
                                    min={0}
                                    max={120}
                                    value={form.data.overtime_tolerance_minutes}
                                    onChange={(event) => form.setData('overtime_tolerance_minutes', event.target.value)}
                                    required
                                />
                            </Field>
                        </div>
                        <Field label="Warna penanda" htmlFor="shift-color" error={form.errors.color}>
                            <div className="flex items-center gap-2">
                                <input
                                    id="shift-color"
                                    type="color"
                                    className="bg-card h-9 w-14 rounded-lg border"
                                    value={form.data.color}
                                    onChange={(event) => form.setData('color', event.target.value)}
                                />
                                <TextInput
                                    value={form.data.color}
                                    onChange={(event) => form.setData('color', event.target.value)}
                                    className="max-w-32"
                                />
                            </div>
                        </Field>
                        <label className="flex items-center gap-2 text-[13px]">
                            <input
                                type="checkbox"
                                className="accent-primary size-4"
                                checked={form.data.is_active}
                                onChange={(event) => form.setData('is_active', event.target.checked)}
                            />
                            Shift aktif
                        </label>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Menyimpan...' : 'Simpan shift'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
