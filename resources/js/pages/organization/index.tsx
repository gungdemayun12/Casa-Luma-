import { EmptyState } from '@/components/hadir/empty-state';
import { Field, NativeSelect, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { formatWorkDate } from '@/lib/hadir';
import { confirmAction } from '@/utils/swal';
import { Head, router, useForm } from '@inertiajs/react';
import { Building2, CalendarOff, Layers3, Pencil, Plus, Trash2, UsersRound } from 'lucide-react';
import { useState } from 'react';

interface Position {
    id: number;
    name: string;
    is_active: boolean;
    employees_count: number;
}

interface Department {
    id: number;
    code: string;
    name: string;
    employees_count: number;
    positions: Position[];
}

interface LeaveType {
    id: number;
    name: string;
    requires_attachment: boolean;
    is_paid: boolean;
    color: string;
    is_active: boolean;
    requests_count: number;
}

interface Holiday {
    id: number;
    date: string;
    name: string;
    is_national: boolean;
}

interface Props {
    departments: Department[];
    leaveTypes: LeaveType[];
    holidays: Holiday[];
    employeesCount: number;
    canManage: boolean;
}

type DepartmentForm = { code: string; name: string };
type PositionForm = { name: string; department_id: string; is_active: boolean };
type LeaveTypeForm = { name: string; requires_attachment: boolean; is_paid: boolean; color: string; is_active: boolean };
type HolidayForm = { date: string; name: string; is_national: boolean };

export default function Organization({ departments, leaveTypes, holidays, employeesCount, canManage }: Props) {
    const [departmentOpen, setDepartmentOpen] = useState(false);
    const [editingDepartment, setEditingDepartment] = useState<Department | null>(null);
    const [positionOpen, setPositionOpen] = useState(false);
    const [editingPosition, setEditingPosition] = useState<Position | null>(null);
    const [leaveOpen, setLeaveOpen] = useState(false);
    const [editingLeave, setEditingLeave] = useState<LeaveType | null>(null);
    const [holidayOpen, setHolidayOpen] = useState(false);

    const departmentForm = useForm<DepartmentForm>({ code: '', name: '' });
    const positionForm = useForm<PositionForm>({ name: '', department_id: '', is_active: true });
    const leaveForm = useForm<LeaveTypeForm>({ name: '', requires_attachment: false, is_paid: true, color: '#4f7a68', is_active: true });
    const holidayForm = useForm<HolidayForm>({ date: '', name: '', is_national: true });

    const openDepartment = (department?: Department) => {
        setEditingDepartment(department ?? null);
        departmentForm.setData({ code: department?.code ?? '', name: department?.name ?? '' });
        departmentForm.clearErrors();
        setDepartmentOpen(true);
    };

    const openPosition = (departmentId?: number, position?: Position) => {
        setEditingPosition(position ?? null);
        positionForm.setData({
            name: position?.name ?? '',
            department_id: String(departmentId ?? ''),
            is_active: position?.is_active ?? true,
        });
        positionForm.clearErrors();
        setPositionOpen(true);
    };

    const openLeave = (type?: LeaveType) => {
        setEditingLeave(type ?? null);
        leaveForm.setData({
            name: type?.name ?? '',
            requires_attachment: type?.requires_attachment ?? false,
            is_paid: type?.is_paid ?? true,
            color: type?.color ?? '#4f7a68',
            is_active: type?.is_active ?? true,
        });
        leaveForm.clearErrors();
        setLeaveOpen(true);
    };

    const submitDepartment = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setDepartmentOpen(false) };
        if (editingDepartment) departmentForm.put(`/organization/departments/${editingDepartment.id}`, options);
        else departmentForm.post('/organization/departments', options);
    };

    const submitPosition = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setPositionOpen(false) };
        if (editingPosition) positionForm.put(`/organization/positions/${editingPosition.id}`, options);
        else positionForm.post('/organization/positions', options);
    };

    const submitLeave = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setLeaveOpen(false) };
        if (editingLeave) leaveForm.put(`/organization/leave-types/${editingLeave.id}`, options);
        else leaveForm.post('/organization/leave-types', options);
    };

    const submitHoliday = (event: React.FormEvent) => {
        event.preventDefault();
        holidayForm.post('/organization/holidays', {
            preserveScroll: true,
            onSuccess: () => {
                setHolidayOpen(false);
                holidayForm.reset();
            },
        });
    };

    const confirmDelete = async (url: string) => {
        const res = await confirmAction('Konfirmasi Hapus', 'Hapus data ini? Tindakan ini tercatat di audit log.', 'Ya, hapus');
        if (res.isConfirmed) {
            router.delete(url, { preserveScroll: true });
        }
    };

    const activeLeave = leaveTypes.filter((type) => type.is_active).length;
    const totalPositions = departments.reduce((total, department) => total + department.positions.length, 0);

    return (
        <AppLayout breadcrumbs={[{ title: 'Struktur & kebijakan', href: '/organization' }]}>
            <Head title="Struktur & kebijakan" />
            <PageShell>
                <PageHeader
                    eyebrow="Organisasi"
                    title="Struktur & kebijakan"
                    description="Departemen, jabatan, jenis cuti, dan hari libur menjadi dasar penjadwalan serta perhitungan absensi."
                />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Departemen" value={departments.length} icon={Building2} hint="Unit kerja aktif" />
                    <StatCard label="Jabatan" value={totalPositions} icon={Layers3} hint="Posisi terdaftar" tone="info" />
                    <StatCard label="Karyawan aktif" value={employeesCount} icon={UsersRound} hint="Dari seluruh departemen" tone="success" />
                    <StatCard
                        label="Jenis cuti"
                        value={`${activeLeave}/${leaveTypes.length}`}
                        icon={CalendarOff}
                        hint="Aktif dari total jenis"
                        tone="warning"
                    />
                </div>

                <SectionCard
                    title="Departemen"
                    description="Departemen menentukan cakupan tim atasan dan rekap laporan."
                    actions={
                        canManage && (
                            <Button size="sm" onClick={() => openDepartment()}>
                                <Plus /> Departemen
                            </Button>
                        )
                    }
                    bleed
                >
                    {departments.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Building2}
                                title="Belum ada departemen"
                                description="Tambahkan departemen pertama agar karyawan dapat ditempatkan."
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {departments.map((department) => (
                                <div key={department.id} className="p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-semibold">{department.name}</h3>
                                                <span className="mono bg-muted rounded-md border px-1.5 py-0.5 text-[10px]">{department.code}</span>
                                                <StatusBadge tone="neutral">{department.employees_count} karyawan</StatusBadge>
                                            </div>
                                            <p className="text-muted-foreground mt-1 text-[12px]">
                                                {department.positions.length} jabatan ·{' '}
                                                {department.positions.reduce((total, position) => total + position.employees_count, 0)} penempatan
                                            </p>
                                        </div>
                                        {canManage && (
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <Button size="sm" variant="outline" onClick={() => openPosition(department.id)}>
                                                    <Plus /> Jabatan
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => openDepartment(department)}
                                                    aria-label={`Ubah ${department.name}`}
                                                >
                                                    <Pencil />
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    className="text-danger"
                                                    onClick={() => confirmDelete(`/organization/departments/${department.id}`)}
                                                    aria-label={`Hapus ${department.name}`}
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                    {department.positions.length > 0 && (
                                        <ul className="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                            {department.positions.map((position) => (
                                                <li key={position.id} className="surface-flat flex items-center justify-between gap-2 px-3 py-2">
                                                    <div className="min-w-0">
                                                        <p className="truncate text-[13px] font-medium">{position.name}</p>
                                                        <p className="text-muted-foreground text-[11px]">{position.employees_count} karyawan</p>
                                                    </div>
                                                    <div className="flex items-center gap-1">
                                                        {!position.is_active && <StatusBadge tone="neutral">Nonaktif</StatusBadge>}
                                                        {canManage && (
                                                            <>
                                                                <Button
                                                                    size="icon"
                                                                    variant="ghost"
                                                                    className="size-8"
                                                                    onClick={() => openPosition(department.id, position)}
                                                                    aria-label={`Ubah jabatan ${position.name}`}
                                                                >
                                                                    <Pencil className="size-3.5" />
                                                                </Button>
                                                                <Button
                                                                    size="icon"
                                                                    variant="ghost"
                                                                    className="text-danger size-8"
                                                                    onClick={() => confirmDelete(`/organization/positions/${position.id}`)}
                                                                    aria-label={`Hapus jabatan ${position.name}`}
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                </Button>
                                                            </>
                                                        )}
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </SectionCard>

                <div className="grid items-start gap-6 xl:grid-cols-2">
                    <SectionCard
                        title="Jenis cuti"
                        description="Tentukan apakah jenis cuti wajib lampiran dan tetap dibayar."
                        actions={
                            canManage && (
                                <Button size="sm" onClick={() => openLeave()}>
                                    <Plus /> Jenis cuti
                                </Button>
                            )
                        }
                        bleed
                    >
                        {leaveTypes.length === 0 ? (
                            <div className="p-5">
                                <EmptyState
                                    icon={CalendarOff}
                                    title="Belum ada jenis cuti"
                                    description="Tambahkan jenis cuti yang berlaku di perusahaan."
                                />
                            </div>
                        ) : (
                            <div className="divide-y">
                                {leaveTypes.map((type) => (
                                    <div key={type.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                                        <div className="flex min-w-0 items-center gap-2.5">
                                            <span className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: type.color }} aria-hidden />
                                            <div className="min-w-0">
                                                <p className="truncate text-[13px] font-medium">{type.name}</p>
                                                <p className="text-muted-foreground text-[11px]">
                                                    {type.requests_count} pengajuan · {type.is_paid ? 'Dibayar' : 'Tidak dibayar'}
                                                    {type.requires_attachment ? ' · Wajib lampiran' : ''}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <StatusBadge tone={type.is_active ? 'success' : 'neutral'}>
                                                {type.is_active ? 'Aktif' : 'Nonaktif'}
                                            </StatusBadge>
                                            {canManage && (
                                                <>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-8"
                                                        onClick={() => openLeave(type)}
                                                        aria-label={`Ubah ${type.name}`}
                                                    >
                                                        <Pencil className="size-3.5" />
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        className="text-danger size-8"
                                                        onClick={() => confirmDelete(`/organization/leave-types/${type.id}`)}
                                                        aria-label={`Hapus ${type.name}`}
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </SectionCard>

                    <SectionCard
                        title="Hari libur"
                        description="Hari libur nasional dan perusahaan memengaruhi status absensi serta faktor lembur."
                        actions={
                            canManage && (
                                <Button size="sm" onClick={() => setHolidayOpen(true)}>
                                    <Plus /> Hari libur
                                </Button>
                            )
                        }
                        bleed
                    >
                        {holidays.length === 0 ? (
                            <div className="p-5">
                                <EmptyState
                                    icon={CalendarOff}
                                    title="Belum ada hari libur"
                                    description="Tambahkan hari libur agar perhitungan lembur tepat."
                                />
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {holidays.map((holiday) => (
                                    <li key={holiday.id} className="flex items-center justify-between gap-3 px-5 py-3">
                                        <div className="min-w-0">
                                            <p className="text-[13px] font-medium">{holiday.name}</p>
                                            <p className="text-muted-foreground mono tabular text-[11px]">
                                                {formatWorkDate(holiday.date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <StatusBadge tone={holiday.is_national ? 'info' : 'neutral'}>
                                                {holiday.is_national ? 'Nasional' : 'Perusahaan'}
                                            </StatusBadge>
                                            {canManage && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    className="text-danger size-8"
                                                    onClick={() => confirmDelete(`/organization/holidays/${holiday.id}`)}
                                                    aria-label={`Hapus ${holiday.name}`}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>
            </PageShell>

            <Dialog open={departmentOpen} onOpenChange={setDepartmentOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{editingDepartment ? 'Ubah departemen' : 'Tambah departemen'}</DialogTitle>
                        <DialogDescription>Kode harus unik dalam satu perusahaan.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitDepartment} className="space-y-4">
                        <Field label="Kode" htmlFor="department-code" required error={departmentForm.errors.code}>
                            <TextInput
                                id="department-code"
                                value={departmentForm.data.code}
                                onChange={(event) => departmentForm.setData('code', event.target.value.toUpperCase())}
                                placeholder="OPS"
                                required
                            />
                        </Field>
                        <Field label="Nama departemen" htmlFor="department-name" required error={departmentForm.errors.name}>
                            <TextInput
                                id="department-name"
                                value={departmentForm.data.name}
                                onChange={(event) => departmentForm.setData('name', event.target.value)}
                                placeholder="Operasional"
                                required
                            />
                        </Field>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setDepartmentOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={departmentForm.processing}>
                                {departmentForm.processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={positionOpen} onOpenChange={setPositionOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{editingPosition ? 'Ubah jabatan' : 'Tambah jabatan'}</DialogTitle>
                        <DialogDescription>Jabatan dapat dipindahkan ke departemen lain bila diperlukan.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitPosition} className="space-y-4">
                        <Field label="Nama jabatan" htmlFor="position-name" required error={positionForm.errors.name}>
                            <TextInput
                                id="position-name"
                                value={positionForm.data.name}
                                onChange={(event) => positionForm.setData('name', event.target.value)}
                                placeholder="Supervisor shift"
                                required
                            />
                        </Field>
                        <Field label="Departemen" htmlFor="position-department" error={positionForm.errors.department_id}>
                            <NativeSelect
                                id="position-department"
                                value={positionForm.data.department_id}
                                onChange={(event) => positionForm.setData('department_id', event.target.value)}
                            >
                                <option value="">Tanpa departemen</option>
                                {departments.map((department) => (
                                    <option key={department.id} value={department.id}>
                                        {department.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <label className="flex items-center gap-2 text-[13px]">
                            <input
                                type="checkbox"
                                className="accent-primary size-4"
                                checked={positionForm.data.is_active}
                                onChange={(event) => positionForm.setData('is_active', event.target.checked)}
                            />
                            Jabatan aktif
                        </label>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setPositionOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={positionForm.processing}>
                                {positionForm.processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={leaveOpen} onOpenChange={setLeaveOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{editingLeave ? 'Ubah jenis cuti' : 'Tambah jenis cuti'}</DialogTitle>
                        <DialogDescription>Jenis cuti nonaktif tidak akan muncul pada formulir pengajuan.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitLeave} className="space-y-4">
                        <Field label="Nama" htmlFor="leave-name" required error={leaveForm.errors.name}>
                            <TextInput
                                id="leave-name"
                                value={leaveForm.data.name}
                                onChange={(event) => leaveForm.setData('name', event.target.value)}
                                placeholder="Cuti tahunan"
                                required
                            />
                        </Field>
                        <Field label="Warna penanda" htmlFor="leave-color" error={leaveForm.errors.color}>
                            <div className="flex items-center gap-2">
                                <input
                                    id="leave-color"
                                    type="color"
                                    className="bg-card h-9 w-14 rounded-lg border"
                                    value={leaveForm.data.color}
                                    onChange={(event) => leaveForm.setData('color', event.target.value)}
                                />
                                <TextInput
                                    value={leaveForm.data.color}
                                    onChange={(event) => leaveForm.setData('color', event.target.value)}
                                    className="max-w-32"
                                />
                            </div>
                        </Field>
                        <div className="grid gap-2">
                            <label className="flex items-center gap-2 text-[13px]">
                                <input
                                    type="checkbox"
                                    className="accent-primary size-4"
                                    checked={leaveForm.data.is_paid}
                                    onChange={(event) => leaveForm.setData('is_paid', event.target.checked)}
                                />
                                Cuti dibayar
                            </label>
                            <label className="flex items-center gap-2 text-[13px]">
                                <input
                                    type="checkbox"
                                    className="accent-primary size-4"
                                    checked={leaveForm.data.requires_attachment}
                                    onChange={(event) => leaveForm.setData('requires_attachment', event.target.checked)}
                                />
                                Wajib lampiran
                            </label>
                            {editingLeave && (
                                <label className="flex items-center gap-2 text-[13px]">
                                    <input
                                        type="checkbox"
                                        className="accent-primary size-4"
                                        checked={leaveForm.data.is_active}
                                        onChange={(event) => leaveForm.setData('is_active', event.target.checked)}
                                    />
                                    Jenis cuti aktif
                                </label>
                            )}
                        </div>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setLeaveOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={leaveForm.processing}>
                                {leaveForm.processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={holidayOpen} onOpenChange={setHolidayOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Tambah hari libur</DialogTitle>
                        <DialogDescription>Satu tanggal hanya boleh tercatat sekali.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitHoliday} className="space-y-4">
                        <Field label="Tanggal" htmlFor="holiday-date" required error={holidayForm.errors.date}>
                            <TextInput
                                id="holiday-date"
                                type="date"
                                value={holidayForm.data.date}
                                onChange={(event) => holidayForm.setData('date', event.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Nama hari libur" htmlFor="holiday-name" required error={holidayForm.errors.name}>
                            <TextInput
                                id="holiday-name"
                                value={holidayForm.data.name}
                                onChange={(event) => holidayForm.setData('name', event.target.value)}
                                placeholder="Hari Kemerdekaan"
                                required
                            />
                        </Field>
                        <label className="flex items-center gap-2 text-[13px]">
                            <input
                                type="checkbox"
                                className="accent-primary size-4"
                                checked={holidayForm.data.is_national}
                                onChange={(event) => holidayForm.setData('is_national', event.target.checked)}
                            />
                            Hari libur nasional
                        </label>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setHolidayOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={holidayForm.processing}>
                                {holidayForm.processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
