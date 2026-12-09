import { EmptyState } from '@/components/hadir/empty-state';
import { CheckboxField, Field, FilterBar, FilterField, InlineAlert, NativeSelect, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { formatMonth, formatWorkDate } from '@/lib/hadir';
import { confirmAction } from '@/utils/swal';
import { Head, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CalendarDays, ChevronLeft, ChevronRight, Clock3, Send } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface Day {
    date: string;
    day: number;
    weekday: number;
    is_weekend: boolean;
    is_weekly_off: boolean;
    is_today: boolean;
    holiday: string | null;
}

interface Schedule {
    id: number;
    employee: { id: number; name: string; employee_code: string } | null;
    department: { id: number; name: string } | null;
    work_date: string;
    shift: { id: number; name: string; color: string; crosses_midnight: boolean; start_time: string; end_time: string } | null;
    location: { id: number; name: string } | null;
    status: string;
    published_at: string | null;
    conflicts: string[];
}

interface Option {
    id: number;
    name: string;
    employee_code?: string;
    start_time?: string;
    end_time?: string;
    color?: string;
}

interface RowEmployee {
    id: number;
    name: string;
    employee_code: string;
    department: { id: number; name: string } | null;
}

interface Pagination {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

interface Props {
    month: string;
    days: Day[];
    schedules: Schedule[];
    employeeRows: RowEmployee[];
    pagination: Pagination;
    filters: { month: string; department: string | null; employee: string | null; shift: string | null; status: string };
    stats: { total: number; published: number; draft: number; conflicts: number };
    options: { departments: Option[]; employees: Option[]; shifts: Option[]; locations: Option[] };
    canManage: boolean;
    canPublish: boolean;
    currentLock: string | null;
}

const WEEKDAYS = [
    { value: 1, label: 'Sen' },
    { value: 2, label: 'Sel' },
    { value: 3, label: 'Rab' },
    { value: 4, label: 'Kam' },
    { value: 5, label: 'Jum' },
    { value: 6, label: 'Sab' },
    { value: 7, label: 'Min' },
];

export default function Schedules({
    month,
    days,
    schedules,
    employeeRows,
    pagination,
    filters,
    stats,
    options,
    canManage,
    canPublish,
    currentLock,
}: Props) {
    const [assignOpen, setAssignOpen] = useState(false);
    const [publishOpen, setPublishOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [editing, setEditing] = useState<Schedule | null>(null);
    const [employeeSearch, setEmployeeSearch] = useState('');

    const assignForm = useForm<{
        employee_ids: number[];
        start_date: string;
        end_date: string;
        weekdays: number[];
        shift_id: string;
        work_location_id: string;
        overwrite: boolean;
    }>({
        employee_ids: [],
        start_date: `${month}-01`,
        end_date: days[days.length - 1]?.date ?? `${month}-28`,
        weekdays: [1, 2, 3, 4, 5],
        shift_id: String(options.shifts[0]?.id ?? ''),
        work_location_id: '',
        overwrite: false,
    });

    const publishForm = useForm({
        from_date: `${month}-01`,
        to_date: days[days.length - 1]?.date ?? `${month}-28`,
        department_id: filters.department ?? '',
    });

    const editForm = useForm({ shift_id: '', work_location_id: '', status: 'draft' });

    const shiftDate = (offset: number) => {
        const [year, monthValue] = month.split('-').map(Number);
        const date = new Date(Date.UTC(year, monthValue - 1 + offset, 1));
        const nextMonth = `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`;
        router.get('/schedules', { ...filters, month: nextMonth }, { preserveState: true, preserveScroll: true });
    };

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const params: Record<string, string> = { month: String(data.get('month') ?? month) };
        ['department', 'employee', 'shift', 'status'].forEach((key) => {
            const value = String(data.get(key) ?? '');
            if (value) params[key] = value;
        });
        router.get('/schedules', params, { preserveState: true, preserveScroll: true });
    };

    const rows = useMemo(() => {
        const cellsByEmployee = new Map<number, Map<string, Schedule>>();
        schedules.forEach((schedule) => {
            if (!schedule.employee) return;
            const cells = cellsByEmployee.get(schedule.employee.id) ?? new Map<string, Schedule>();
            cells.set(schedule.work_date, schedule);
            cellsByEmployee.set(schedule.employee.id, cells);
        });

        return employeeRows.map((employee) => ({
            employee,
            department: employee.department,
            cells: cellsByEmployee.get(employee.id) ?? new Map<string, Schedule>(),
        }));
    }, [employeeRows, schedules]);

    const goToPage = (page: number) => {
        if (page < 1 || page > pagination.last_page) return;
        router.get('/schedules', { ...filters, page }, { preserveState: true, preserveScroll: true });
    };

    const filteredEmployees = options.employees.filter((employee) => {
        const term = employeeSearch.trim().toLowerCase();
        if (!term) return true;
        return employee.name.toLowerCase().includes(term) || (employee.employee_code ?? '').toLowerCase().includes(term);
    });

    const openEdit = (schedule: Schedule) => {
        setEditing(schedule);
        editForm.setData({
            shift_id: String(schedule.shift?.id ?? ''),
            work_location_id: String(schedule.location?.id ?? ''),
            status: schedule.status,
        });
        editForm.clearErrors();
        setEditOpen(true);
    };

    const submitEdit = (event: FormEvent) => {
        event.preventDefault();
        if (!editing) return;
        editForm.put(`/schedules/${editing.id}`, { preserveScroll: true, onSuccess: () => setEditOpen(false) });
    };

    const submitAssign = (event: FormEvent) => {
        event.preventDefault();
        assignForm.post('/schedules', {
            preserveScroll: true,
            onSuccess: () => {
                setAssignOpen(false);
                assignForm.reset('employee_ids');
            },
        });
    };

    const toggleEmployee = (id: number) => {
        const current = assignForm.data.employee_ids;
        assignForm.setData('employee_ids', current.includes(id) ? current.filter((item) => item !== id) : [...current, id]);
    };

    const toggleWeekday = (value: number) => {
        const current = assignForm.data.weekdays;
        assignForm.setData('weekdays', current.includes(value) ? current.filter((item) => item !== value) : [...current, value]);
    };

    const locked = currentLock === month;

    return (
        <AppLayout breadcrumbs={[{ title: 'Jadwal', href: '/schedules' }]}>
            <Head title="Jadwal" />
            <PageShell wide>
                <PageHeader
                    eyebrow="Operasional"
                    title="Jadwal kerja"
                    description="Susun penugasan shift per karyawan, periksa konflik, lalu publikasikan agar terlihat di aplikasi karyawan."
                    actions={
                        (canManage || canPublish) && (
                            <>
                                {canPublish && (
                                    <Button className="min-h-11" variant="outline" onClick={() => setPublishOpen(true)}>
                                        <Send /> Publikasikan
                                    </Button>
                                )}
                                {canManage && (
                                    <Button className="min-h-11" onClick={() => setAssignOpen(true)} disabled={locked}>
                                        <CalendarDays /> Susun jadwal
                                    </Button>
                                )}
                            </>
                        )
                    }
                />

                {locked && (
                    <InlineAlert tone="warning" title="Periode terkunci">
                        {formatMonth(month)} sudah dikunci. Buka kunci di halaman payroll sebelum mengubah jadwal.
                    </InlineAlert>
                )}

                <div className="grid gap-4 sm:grid-cols-4">
                    <StatCard label="Total jadwal" value={stats.total} icon={CalendarDays} hint={formatMonth(month)} />
                    <StatCard label="Terbit" value={stats.published} icon={Send} hint="Terlihat oleh karyawan" tone="success" />
                    <StatCard label="Draf" value={stats.draft} icon={Clock3} hint="Belum dipublikasikan" tone="warning" />
                    <StatCard
                        label="Konflik"
                        value={stats.conflicts}
                        icon={AlertTriangle}
                        hint="Halaman ini"
                        tone={stats.conflicts > 0 ? 'danger' : 'neutral'}
                    />
                </div>

                <FilterBar onSubmit={applyFilters}>
                    <FilterField label="Bulan" htmlFor="schedule-month">
                        <TextInput id="schedule-month" type="month" name="month" defaultValue={filters.month} />
                    </FilterField>
                    <FilterField label="Departemen" htmlFor="schedule-department">
                        <NativeSelect id="schedule-department" name="department" defaultValue={filters.department ?? ''}>
                            <option value="">Semua departemen</option>
                            {options.departments.map((department) => (
                                <option key={department.id} value={department.id}>
                                    {department.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Karyawan" htmlFor="schedule-employee">
                        <NativeSelect id="schedule-employee" name="employee" defaultValue={filters.employee ?? ''}>
                            <option value="">Semua karyawan</option>
                            {options.employees.map((employee) => (
                                <option key={employee.id} value={employee.id}>
                                    {employee.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Shift" htmlFor="schedule-shift">
                        <NativeSelect id="schedule-shift" name="shift" defaultValue={filters.shift ?? ''}>
                            <option value="">Semua shift</option>
                            {options.shifts.map((shift) => (
                                <option key={shift.id} value={shift.id}>
                                    {shift.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Status" htmlFor="schedule-status">
                        <NativeSelect id="schedule-status" name="status" defaultValue={filters.status}>
                            <option value="">Semua status</option>
                            <option value="draft">Draf</option>
                            <option value="published">Terbit</option>
                        </NativeSelect>
                    </FilterField>
                </FilterBar>

                <SectionCard
                    title={`Kalender ${formatMonth(month)}`}
                    description={`Menampilkan ${pagination.from ?? 0}–${pagination.to ?? 0} dari ${pagination.total} karyawan`}
                    actions={
                        <div className="flex items-center gap-1">
                            <Button size="icon" variant="outline" onClick={() => shiftDate(-1)} aria-label="Bulan sebelumnya">
                                <ChevronLeft />
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => router.get('/schedules', { ...filters, month: new Date().toISOString().slice(0, 7) })}
                            >
                                Bulan ini
                            </Button>
                            <Button size="icon" variant="outline" onClick={() => shiftDate(1)} aria-label="Bulan berikutnya">
                                <ChevronRight />
                            </Button>
                        </div>
                    }
                    bleed
                >
                    {rows.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={CalendarDays}
                                title="Belum ada jadwal pada periode ini"
                                description={
                                    canManage
                                        ? 'Gunakan Susun jadwal untuk menugaskan shift secara massal.'
                                        : 'Jadwal akan tampil setelah disusun oleh HR.'
                                }
                                action={
                                    canManage && (
                                        <Button onClick={() => setAssignOpen(true)} disabled={locked}>
                                            <CalendarDays /> Susun jadwal
                                        </Button>
                                    )
                                }
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-[11px]">
                                <thead>
                                    <tr className="border-b">
                                        <th className="bg-card sticky left-0 z-20 min-w-44 border-r px-3 py-2 text-left font-semibold">Karyawan</th>
                                        {days.map((day) => (
                                            <th
                                                key={day.date}
                                                scope="col"
                                                className={`min-w-11 border-r px-1 py-1.5 text-center font-medium ${
                                                    day.is_weekly_off ? 'bg-danger/10' : day.is_weekend ? 'bg-muted/50' : ''
                                                } ${day.is_today ? 'bg-accent' : ''}`}
                                                title={
                                                    day.holiday ??
                                                    (day.is_weekly_off
                                                        ? 'Libur mingguan'
                                                        : formatWorkDate(day.date, { weekday: 'long', day: 'numeric', month: 'long' }))
                                                }
                                            >
                                                <span className={`block text-[9px] ${day.is_weekly_off ? 'text-danger' : 'text-muted-foreground'}`}>
                                                    {WEEKDAYS[day.weekday - 1]?.label}
                                                </span>
                                                <span className={`mono tabular block ${day.is_today ? 'text-primary font-bold' : ''}`}>
                                                    {day.day}
                                                </span>
                                                {day.holiday && (
                                                    <span className="bg-danger mx-auto mt-0.5 block size-1 rounded-full" aria-label="Hari libur" />
                                                )}
                                                {!day.holiday && day.is_weekly_off && (
                                                    <span
                                                        className="bg-danger mx-auto mt-0.5 block size-1 rounded-full"
                                                        aria-label="Libur mingguan"
                                                    />
                                                )}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr key={row.employee.id} className="border-b">
                                            <th scope="row" className="bg-card sticky left-0 z-10 min-w-44 border-r px-3 py-2 text-left font-normal">
                                                <p className="truncate font-medium">{row.employee.name}</p>
                                                <p className="mono text-muted-foreground truncate text-[9px]">{row.employee.employee_code}</p>
                                            </th>
                                            {days.map((day) => {
                                                const schedule = row.cells.get(day.date);
                                                return (
                                                    <td
                                                        key={day.date}
                                                        className={`border-r p-0.5 align-top ${
                                                            day.is_weekly_off ? 'bg-danger/5' : day.is_weekend ? 'bg-muted/40' : ''
                                                        }`}
                                                    >
                                                        {schedule ? (
                                                            <button
                                                                type="button"
                                                                onClick={() => openEdit(schedule)}
                                                                className={`focus-visible:ring-ring block w-full rounded-md border px-1 py-1 text-left transition-colors hover:opacity-85 focus-visible:ring-2 ${
                                                                    schedule.status === 'published'
                                                                        ? 'border-primary/25 bg-accent'
                                                                        : 'bg-muted border-dashed'
                                                                }`}
                                                                title={`${schedule.shift?.name ?? 'Tanpa shift'} ${schedule.shift?.start_time ?? ''}–${schedule.shift?.end_time ?? ''}${schedule.conflicts.length ? ' · konflik' : ''}`}
                                                            >
                                                                <span className="flex items-center gap-1">
                                                                    <span
                                                                        className="size-1.5 shrink-0 rounded-full"
                                                                        style={{ backgroundColor: schedule.shift?.color ?? '#64748b' }}
                                                                        aria-hidden
                                                                    />
                                                                    <span className="mono truncate text-[9px] font-semibold">
                                                                        {schedule.shift?.start_time?.slice(0, 5) ?? '—'}
                                                                    </span>
                                                                    {schedule.conflicts.length > 0 && (
                                                                        <AlertTriangle className="text-warning size-2.5 shrink-0" aria-hidden />
                                                                    )}
                                                                </span>
                                                                <span className="text-muted-foreground mt-0.5 block truncate text-[9px]">
                                                                    {schedule.shift?.name ?? '—'}
                                                                </span>
                                                            </button>
                                                        ) : (
                                                            <span className="block min-h-8" aria-hidden />
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {pagination.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t px-5 py-3">
                            <p className="text-muted-foreground text-[11px]">
                                Karyawan {pagination.from ?? 0}–{pagination.to ?? 0} dari {pagination.total}
                            </p>
                            <div className="flex items-center gap-2">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={pagination.current_page <= 1}
                                    onClick={() => goToPage(pagination.current_page - 1)}
                                >
                                    Sebelumnya
                                </Button>
                                <span className="mono tabular text-muted-foreground text-[11px]">
                                    {pagination.current_page} / {pagination.last_page}
                                </span>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={pagination.current_page >= pagination.last_page}
                                    onClick={() => goToPage(pagination.current_page + 1)}
                                >
                                    Berikutnya
                                </Button>
                            </div>
                        </div>
                    )}
                </SectionCard>

                <div className="text-muted-foreground flex flex-wrap items-center gap-4 text-[11px]">
                    <span className="inline-flex items-center gap-1.5">
                        <span className="border-primary/25 bg-accent size-2.5 rounded-sm border" aria-hidden /> Terbit
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <span className="bg-muted size-2.5 rounded-sm border border-dashed" aria-hidden /> Draf
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <span className="bg-danger size-1.5 rounded-full" aria-hidden /> Hari libur
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <span className="bg-danger/10 border-danger/30 size-2.5 rounded-sm border" aria-hidden /> Minggu, libur mingguan
                    </span>
                </div>
            </PageShell>

            <Dialog open={assignOpen} onOpenChange={setAssignOpen}>
                <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Susun jadwal massal</DialogTitle>
                        <DialogDescription>
                            Pilih karyawan, rentang tanggal, dan shift. Jadwal yang sudah ada dilewati kecuali Anda memilih timpa.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitAssign} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Mulai" htmlFor="assign-start" required error={assignForm.errors.start_date}>
                                <TextInput
                                    id="assign-start"
                                    type="date"
                                    value={assignForm.data.start_date}
                                    onChange={(event) => assignForm.setData('start_date', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Selesai" htmlFor="assign-end" required error={assignForm.errors.end_date}>
                                <TextInput
                                    id="assign-end"
                                    type="date"
                                    value={assignForm.data.end_date}
                                    onChange={(event) => assignForm.setData('end_date', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Shift" htmlFor="assign-shift" required error={assignForm.errors.shift_id}>
                                <NativeSelect
                                    id="assign-shift"
                                    value={assignForm.data.shift_id}
                                    onChange={(event) => assignForm.setData('shift_id', event.target.value)}
                                    required
                                >
                                    <option value="">Pilih shift</option>
                                    {options.shifts.map((shift) => (
                                        <option key={shift.id} value={shift.id}>
                                            {shift.name} · {shift.start_time?.slice(0, 5)}–{shift.end_time?.slice(0, 5)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field label="Lokasi" htmlFor="assign-location" error={assignForm.errors.work_location_id}>
                                <NativeSelect
                                    id="assign-location"
                                    value={assignForm.data.work_location_id}
                                    onChange={(event) => assignForm.setData('work_location_id', event.target.value)}
                                >
                                    <option value="">Ikuti lokasi karyawan</option>
                                    {options.locations.map((location) => (
                                        <option key={location.id} value={location.id}>
                                            {location.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </div>
                        <div>
                            <p className="mb-1.5 text-[13px] font-medium">Hari kerja</p>
                            <div className="flex flex-wrap gap-1.5">
                                {WEEKDAYS.map((day) => (
                                    <button
                                        key={day.value}
                                        type="button"
                                        onClick={() => toggleWeekday(day.value)}
                                        aria-pressed={assignForm.data.weekdays.includes(day.value)}
                                        className={`min-h-9 rounded-lg border px-3 text-[12px] font-medium transition-colors ${
                                            assignForm.data.weekdays.includes(day.value)
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'bg-card hover:bg-accent'
                                        }`}
                                    >
                                        {day.label}
                                    </button>
                                ))}
                            </div>
                            {assignForm.errors.weekdays && <p className="text-danger mt-1 text-[11px]">{assignForm.errors.weekdays}</p>}
                        </div>
                        <div>
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <p className="text-[13px] font-medium">Karyawan ({assignForm.data.employee_ids.length} dipilih)</p>
                                <TextInput
                                    className="h-8 max-w-52"
                                    value={employeeSearch}
                                    onChange={(event) => setEmployeeSearch(event.target.value)}
                                    placeholder="Cari karyawan"
                                    aria-label="Cari karyawan untuk penugasan"
                                />
                            </div>
                            {assignForm.errors.employee_ids && <p className="text-danger mb-1 text-[11px]">{assignForm.errors.employee_ids}</p>}
                            <div className="max-h-56 space-y-1 overflow-y-auto rounded-xl border p-2">
                                {filteredEmployees.length === 0 && (
                                    <p className="text-muted-foreground p-2 text-[12px]">Tidak ada karyawan yang cocok.</p>
                                )}
                                {filteredEmployees.map((employee) => (
                                    <label
                                        key={employee.id}
                                        className="hover:bg-muted/60 flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-[12px]"
                                    >
                                        <input
                                            type="checkbox"
                                            className="accent-primary size-4"
                                            checked={assignForm.data.employee_ids.includes(employee.id)}
                                            onChange={() => toggleEmployee(employee.id)}
                                        />
                                        <span className="min-w-0 flex-1 truncate">{employee.name}</span>
                                        <span className="mono text-muted-foreground text-[10px]">{employee.employee_code}</span>
                                    </label>
                                ))}
                            </div>
                            <div className="mt-2 flex gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        assignForm.setData(
                                            'employee_ids',
                                            filteredEmployees.map((employee) => employee.id),
                                        )
                                    }
                                >
                                    Pilih semua hasil
                                </Button>
                                <Button type="button" size="sm" variant="ghost" onClick={() => assignForm.setData('employee_ids', [])}>
                                    Kosongkan
                                </Button>
                            </div>
                        </div>
                        <CheckboxField
                            id="assign-overwrite"
                            label="Timpa jadwal yang sudah ada"
                            description="Jadwal yang ditimpa kembali berstatus draf dan harus dipublikasikan ulang."
                            checked={assignForm.data.overwrite}
                            onChange={(value) => assignForm.setData('overwrite', value)}
                        />
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setAssignOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={assignForm.processing || assignForm.data.employee_ids.length === 0}>
                                {assignForm.processing ? 'Menyusun...' : 'Susun jadwal'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={publishOpen} onOpenChange={setPublishOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Publikasikan jadwal</DialogTitle>
                        <DialogDescription>Jadwal draf pada rentang ini akan terlihat oleh karyawan setelah dipublikasikan.</DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            publishForm.post('/schedules/publish', { preserveScroll: true, onSuccess: () => setPublishOpen(false) });
                        }}
                        className="space-y-4"
                    >
                        <Field label="Dari tanggal" htmlFor="publish-from" required error={publishForm.errors.from_date}>
                            <TextInput
                                id="publish-from"
                                type="date"
                                value={publishForm.data.from_date}
                                onChange={(event) => publishForm.setData('from_date', event.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Sampai tanggal" htmlFor="publish-to" required error={publishForm.errors.to_date}>
                            <TextInput
                                id="publish-to"
                                type="date"
                                value={publishForm.data.to_date}
                                onChange={(event) => publishForm.setData('to_date', event.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Batasi departemen" htmlFor="publish-department" error={publishForm.errors.department_id}>
                            <NativeSelect
                                id="publish-department"
                                value={publishForm.data.department_id}
                                onChange={(event) => publishForm.setData('department_id', event.target.value)}
                            >
                                <option value="">Semua departemen</option>
                                {options.departments.map((department) => (
                                    <option key={department.id} value={department.id}>
                                        {department.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setPublishOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={publishForm.processing}>
                                {publishForm.processing ? 'Mempublikasikan...' : 'Publikasikan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={editOpen} onOpenChange={setEditOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Ubah jadwal</DialogTitle>
                        <DialogDescription>
                            {editing?.employee?.name} ·{' '}
                            {editing ? formatWorkDate(editing.work_date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : ''}
                        </DialogDescription>
                    </DialogHeader>
                    {editing && editing.conflicts.length > 0 && (
                        <InlineAlert tone="warning" title="Konflik terdeteksi">
                            <ul className="list-disc pl-4">
                                {editing.conflicts.map((conflict) => (
                                    <li key={conflict}>{conflict}</li>
                                ))}
                            </ul>
                        </InlineAlert>
                    )}
                    <form onSubmit={submitEdit} className="space-y-4">
                        <Field label="Shift" htmlFor="edit-shift" required error={editForm.errors.shift_id}>
                            <NativeSelect
                                id="edit-shift"
                                value={editForm.data.shift_id}
                                onChange={(event) => editForm.setData('shift_id', event.target.value)}
                                required
                            >
                                <option value="">Pilih shift</option>
                                {options.shifts.map((shift) => (
                                    <option key={shift.id} value={shift.id}>
                                        {shift.name} · {shift.start_time?.slice(0, 5)}–{shift.end_time?.slice(0, 5)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label="Lokasi" htmlFor="edit-location" error={editForm.errors.work_location_id}>
                            <NativeSelect
                                id="edit-location"
                                value={editForm.data.work_location_id}
                                onChange={(event) => editForm.setData('work_location_id', event.target.value)}
                            >
                                <option value="">Ikuti lokasi karyawan</option>
                                {options.locations.map((location) => (
                                    <option key={location.id} value={location.id}>
                                        {location.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            label="Status"
                            htmlFor="edit-status"
                            error={editForm.errors.status}
                            hint={canPublish ? undefined : 'Hanya HR yang dapat mengubah status jadwal terbit.'}
                        >
                            <NativeSelect
                                id="edit-status"
                                value={editForm.data.status}
                                onChange={(event) => editForm.setData('status', event.target.value)}
                                disabled={!canPublish}
                            >
                                <option value="draft">Draf</option>
                                <option value="published">Terbit</option>
                            </NativeSelect>
                        </Field>
                        <DialogFooter className="flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                className="text-danger mr-auto"
                                onClick={async () => {
                                    if (!editing) return;
                                    const res = await confirmAction('Hapus Jadwal', 'Hapus jadwal ini?', 'Ya, hapus');
                                    if (res.isConfirmed) {
                                        editForm.delete(`/schedules/${editing.id}`, { preserveScroll: true, onSuccess: () => setEditOpen(false) });
                                    }
                                }}
                            >
                                Hapus
                            </Button>
                            <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={editForm.processing}>
                                {editForm.processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
