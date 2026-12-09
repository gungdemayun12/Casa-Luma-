import { EmptyState } from '@/components/hadir/empty-state';
import { Field, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { attendanceMeta, formatDateTime, formatMinutes, formatRupiah, formatTime, formatWorkDate, trustMeta } from '@/lib/hadir';
import { confirmAction } from '@/utils/swal';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { Employee } from './types';

interface Day {
    id: number;
    work_date: string;
    status: string;
    first_in_at: string | null;
    last_out_at: string | null;
    late_minutes: number;
    worked_minutes: number;
    trust_level: string;
}

interface DeviceItem {
    id: number;
    name: string;
    platform: string | null;
    last_seen_at: string | null;
    revoked_at: string | null;
}

interface UpcomingSchedule {
    id: number;
    work_date: string;
    status: string;
    shift: { id: number; name: string; start_time: string; end_time: string; color: string } | null;
    location: { id: number; name: string } | null;
}

export default function Show({
    employee,
    days,
    devices = [],
    upcomingSchedules = [],
    salary,
    canManage,
    canManageSalary = false,
    canRevokeDevice = false,
}: {
    employee: Employee;
    days: Day[];
    devices?: DeviceItem[];
    upcomingSchedules?: UpcomingSchedule[];
    salary: { base_salary: number; fixed_allowance: number; effective_from: string | null } | null;
    canManage: boolean;
    canManageSalary?: boolean;
    canRevokeDevice?: boolean;
}) {
    const form = useForm({});
    const [salaryOpen, setSalaryOpen] = useState(false);
    const salaryForm = useForm({
        base_salary: String(salary?.base_salary ?? 0),
        fixed_allowance: String(salary?.fixed_allowance ?? 0),
        effective_from: new Date().toISOString().slice(0, 10),
        note: '',
    });

    const submitSalary = (event: FormEvent) => {
        event.preventDefault();
        salaryForm.post(`/employees/${employee.id}/salary`, {
            preserveScroll: true,
            onSuccess: () => setSalaryOpen(false),
        });
    };

    const revokeDevice = async (device: DeviceItem) => {
        const res = await confirmAction(
            'Cabut Perangkat',
            `Cabut perangkat "${device.name}"? Perangkat harus mendaftar ulang untuk absen.`,
            'Ya, cabut',
        );
        if (res.isConfirmed) {
            router.post(`/devices/${device.id}/revoke`, {}, { preserveScroll: true });
        }
    };

    const details = [
        ['Email', employee.email],
        ['Telepon', employee.phone],
        ['Departemen', employee.department?.name],
        ['Jabatan', employee.position?.name],
        ['Lokasi kerja', employee.work_location?.name],
        ['Atasan', employee.manager?.name],
        ['Bergabung', employee.join_date ? formatWorkDate(employee.join_date) : null],
        ['Status', employee.status === 'active' ? 'Aktif' : employee.status === 'resigned' ? 'Mengundurkan diri' : 'Nonaktif'],
    ];
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Karyawan', href: '/employees' },
                { title: employee.name, href: `/employees/${employee.id}` },
            ]}
        >
            <Head title={employee.name} />
            <PageShell>
                <PageHeader
                    title={employee.name}
                    description={employee.employee_code}
                    actions={
                        canManage && (
                            <Button className="min-h-11" asChild>
                                <Link href={`/employees/${employee.id}/edit`}>Ubah karyawan</Link>
                            </Button>
                        )
                    }
                />
                <SectionCard title="Profil karyawan">
                    <dl className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        {details.map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-muted-foreground text-sm">{label}</dt>
                                <dd className="mt-1 text-sm font-medium break-words">{value || 'Belum diisi'}</dd>
                            </div>
                        ))}
                    </dl>
                </SectionCard>
                {salary && (
                    <SectionCard
                        title="Komponen gaji"
                        description={salary.effective_from ? `Berlaku sejak ${formatWorkDate(salary.effective_from)}` : 'Belum ada tanggal berlaku'}
                        actions={
                            canManageSalary && (
                                <Button size="sm" variant="outline" onClick={() => setSalaryOpen(true)}>
                                    Ubah gaji
                                </Button>
                            )
                        }
                    >
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <dt className="text-muted-foreground text-sm">Gaji pokok</dt>
                                <dd className="mt-1 text-xl tabular-nums">{formatRupiah(salary.base_salary)}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground text-sm">Tunjangan tetap</dt>
                                <dd className="mt-1 text-xl tabular-nums">{formatRupiah(salary.fixed_allowance)}</dd>
                            </div>
                        </dl>
                    </SectionCard>
                )}
                <div className="grid items-start gap-6 lg:grid-cols-2">
                    <SectionCard title="Perangkat terdaftar" description="Maksimal dua perangkat aktif per karyawan." bleed>
                        {devices.length === 0 ? (
                            <div className="p-5">
                                <EmptyState
                                    compact
                                    title="Belum ada perangkat"
                                    description="Perangkat akan tercatat saat karyawan membuka mode absen ponsel."
                                />
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {devices.map((device) => (
                                    <li key={device.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                                        <div>
                                            <p className="font-medium">{device.name}</p>
                                            <p className="text-muted-foreground text-xs">
                                                {device.platform ?? 'web'} ·{' '}
                                                {device.last_seen_at ? `Aktif ${formatDateTime(device.last_seen_at)}` : 'Baru terdaftar'}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <StatusBadge tone={device.revoked_at ? 'neutral' : 'success'}>
                                                {device.revoked_at ? 'Dicabut' : 'Aktif'}
                                            </StatusBadge>
                                            {!device.revoked_at && canRevokeDevice && (
                                                <Button size="sm" variant="outline" onClick={() => revokeDevice(device)}>
                                                    Cabut
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                    <SectionCard title="Jadwal terdekat" description="Tujuh hari ke depan" bleed>
                        {upcomingSchedules.length === 0 ? (
                            <div className="p-5">
                                <EmptyState compact title="Belum ada jadwal terdekat" description="Jadwal akan muncul setelah ditugaskan." />
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {upcomingSchedules.map((item) => (
                                    <li key={item.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                                        <div>
                                            <p className="font-medium">{formatWorkDate(item.work_date)}</p>
                                            <p className="text-muted-foreground text-xs">
                                                {item.shift?.name ?? 'Shift'} · {item.location?.name ?? 'Lokasi default'}
                                            </p>
                                        </div>
                                        <StatusBadge tone={item.status === 'published' ? 'success' : 'neutral'}>
                                            {item.status === 'published' ? 'Terbit' : 'Draf'}
                                        </StatusBadge>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>
                <SectionCard title="Riwayat kehadiran" description="Maksimal 30 hari pencatatan terakhir" bleed>
                    {days.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                title="Belum ada riwayat kehadiran"
                                description="Kehadiran akan muncul setelah jadwal dan absensi tercatat."
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {days.map((day) => (
                                <Link
                                    href={`/attendance/${day.id}`}
                                    key={day.id}
                                    className="hover:bg-muted/50 focus-visible:ring-ring flex flex-wrap items-center justify-between gap-4 p-5 focus-visible:ring-2"
                                >
                                    <div>
                                        <p className="font-medium">{formatWorkDate(day.work_date)}</p>
                                        <p className="text-muted-foreground mt-1 text-sm tabular-nums">
                                            Masuk {day.first_in_at ? formatTime(day.first_in_at) : 'belum tercatat'} · Pulang{' '}
                                            {day.last_out_at ? formatTime(day.last_out_at) : 'belum tercatat'}
                                        </p>
                                    </div>
                                    <p className="text-sm tabular-nums">
                                        Kerja {formatMinutes(day.worked_minutes)} · Telat {formatMinutes(day.late_minutes)}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <StatusBadge meta={attendanceMeta(day.status)} />
                                        <StatusBadge meta={trustMeta(day.trust_level)} />
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}
                </SectionCard>
                {canManage && employee.status === 'active' && (
                    <SectionCard
                        title="Nonaktifkan karyawan"
                        description="Akun tidak dapat masuk dan perangkat dicabut. Riwayat absensi tetap tersimpan."
                    >
                        <Button
                            className="min-h-11"
                            variant="destructive"
                            disabled={form.processing}
                            onClick={async () => {
                                const res = await confirmAction(
                                    'Nonaktifkan Karyawan',
                                    `Nonaktifkan ${employee.name}? Akun tidak dapat masuk dan perangkat akan dicabut. Riwayat tetap tersimpan.`,
                                    'Ya, nonaktifkan',
                                );
                                if (res.isConfirmed) form.delete(`/employees/${employee.id}`);
                            }}
                        >
                            {form.processing ? 'Memproses...' : 'Nonaktifkan karyawan'}
                        </Button>
                    </SectionCard>
                )}
            </PageShell>
            <Dialog open={salaryOpen} onOpenChange={setSalaryOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Ubah komponen gaji</DialogTitle>
                        <DialogDescription>Nilai lama tetap disimpan sebagai riwayat. Perubahan berlaku mulai tanggal efektif.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitSalary} className="space-y-4">
                        <Field label="Gaji pokok (Rp)" htmlFor="salary-base" required error={salaryForm.errors.base_salary}>
                            <TextInput
                                id="salary-base"
                                type="number"
                                min={0}
                                value={salaryForm.data.base_salary}
                                onChange={(event) => salaryForm.setData('base_salary', event.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Tunjangan tetap (Rp)" htmlFor="salary-allowance" required error={salaryForm.errors.fixed_allowance}>
                            <TextInput
                                id="salary-allowance"
                                type="number"
                                min={0}
                                value={salaryForm.data.fixed_allowance}
                                onChange={(event) => salaryForm.setData('fixed_allowance', event.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Berlaku mulai" htmlFor="salary-effective" required error={salaryForm.errors.effective_from}>
                            <TextInput
                                id="salary-effective"
                                type="date"
                                value={salaryForm.data.effective_from}
                                onChange={(event) => salaryForm.setData('effective_from', event.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Catatan perubahan" htmlFor="salary-note" error={salaryForm.errors.note}>
                            <TextInput
                                id="salary-note"
                                value={salaryForm.data.note}
                                onChange={(event) => salaryForm.setData('note', event.target.value)}
                                placeholder="Mis. Penyesuaian tahunan"
                            />
                        </Field>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setSalaryOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={salaryForm.processing}>
                                {salaryForm.processing ? 'Menyimpan...' : 'Simpan gaji'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
