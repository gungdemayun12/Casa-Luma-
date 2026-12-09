import { BarTrend, MiniGauge } from '@/components/hadir/charts';
import { EmptyState } from '@/components/hadir/empty-state';
import { FilterBar, FilterField, NativeSelect, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { PersonCell } from '@/components/hadir/person';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatMinutes, formatMonth, percent, progressTone } from '@/lib/hadir';
import { Head, router } from '@inertiajs/react';
import { AlertTriangle, BarChart3, CalendarRange, Clock3, Download, FileSpreadsheet, FileText, TimerReset, UsersRound } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface EmployeeRow {
    id: number;
    employee_code: string;
    name: string;
    department: string | null;
    department_id: number | null;
    position: string | null;
    scheduled: number;
    present: number;
    late: number;
    absent: number;
    leave: number;
    leave_days: number;
    late_minutes: number;
    early_leave_minutes: number;
    worked_minutes: number;
    overtime_minutes: number;
    exceptions: number;
    attendance_rate: number;
}

interface DepartmentRow {
    name: string;
    employees: number;
    present: number;
    late: number;
    absent: number;
    scheduled: number;
    attendance_rate: number;
}

interface Props {
    month: string;
    range: { from: string; to: string };
    employees: EmployeeRow[];
    totals: {
        employees: number;
        scheduled: number;
        present: number;
        late: number;
        absent: number;
        leave: number;
        late_minutes: number;
        worked_minutes: number;
        overtime_minutes: number;
        exceptions: number;
        attendance_rate: number;
    };
    trend: { date: string; present: number; late: number; absent: number }[];
    departments: DepartmentRow[];
    attention: EmployeeRow[];
    filters: { month: string; department: string | null };
    departmentOptions: { id: number; name: string }[];
    periods: { value: string; label: string }[];
    canExport: boolean;
}

export default function Reports({
    month,
    range,
    employees,
    totals,
    trend,
    departments,
    attention,
    filters,
    departmentOptions,
    periods,
    canExport,
}: Props) {
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<'name' | 'late' | 'absent' | 'rate'>('name');

    const filtered = employees
        .filter((employee) => {
            const term = search.trim().toLowerCase();
            if (!term) return true;
            return employee.name.toLowerCase().includes(term) || employee.employee_code.toLowerCase().includes(term);
        })
        .sort((a, b) => {
            if (sort === 'late') return b.late - a.late;
            if (sort === 'absent') return b.absent - a.absent;
            if (sort === 'rate') return a.attendance_rate - b.attendance_rate;
            return a.name.localeCompare(b.name, 'id');
        });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const params: Record<string, string> = { month: String(data.get('month') ?? month) };
        const department = String(data.get('department') ?? '');
        if (department) params.department = department;
        router.get('/reports', params, { preserveState: true, preserveScroll: true });
    };

    const exportUrl = (type: 'summary' | 'detail', format: 'excel' | 'pdf' | 'csv') => {
        const params = new URLSearchParams({ month, type, format });
        if (filters.department) params.set('department', filters.department);
        return `/reports/export?${params.toString()}`;
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Laporan', href: '/reports' }]}>
            <Head title="Laporan" />
            <PageShell wide>
                <PageHeader
                    eyebrow="Operasional"
                    title="Laporan kehadiran"
                    description={`Rekap ${formatMonth(month)} · ${range.from} sampai ${range.to}. Angka dihitung dari absensi, jadwal, cuti, dan lembur disetujui.`}
                    actions={
                        canExport && (
                            <div className="flex flex-wrap gap-2">
                                <Button className="min-h-11" variant="outline" asChild>
                                    <a href={exportUrl('summary', 'excel')}>
                                        <FileSpreadsheet /> Rekap Excel
                                    </a>
                                </Button>
                                <Button className="min-h-11" variant="outline" asChild>
                                    <a href={exportUrl('summary', 'pdf')}>
                                        <FileText /> Rekap PDF
                                    </a>
                                </Button>
                                <Button className="min-h-11" variant="outline" asChild>
                                    <a href={exportUrl('detail', 'excel')}>
                                        <FileSpreadsheet /> Detail Excel
                                    </a>
                                </Button>
                                <Button className="min-h-11" asChild>
                                    <a href={exportUrl('detail', 'pdf')}>
                                        <FileText /> Detail PDF
                                    </a>
                                </Button>
                                <Button className="min-h-11" variant="ghost" asChild>
                                    <a href={exportUrl('summary', 'csv')}>
                                        <Download /> CSV
                                    </a>
                                </Button>
                            </div>
                        )
                    }
                />

                <FilterBar onSubmit={submit}>
                    <FilterField label="Periode" htmlFor="report-month">
                        <NativeSelect id="report-month" name="month" defaultValue={filters.month}>
                            {periods.map((period) => (
                                <option key={period.value} value={period.value}>
                                    {period.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Departemen" htmlFor="report-department">
                        <NativeSelect id="report-department" name="department" defaultValue={filters.department ?? ''}>
                            <option value="">Semua departemen</option>
                            {departmentOptions.map((department) => (
                                <option key={department.id} value={department.id}>
                                    {department.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                </FilterBar>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Tingkat kehadiran"
                        value={percent(totals.attendance_rate, 1)}
                        icon={BarChart3}
                        tone={progressTone(totals.attendance_rate)}
                        hint={`${totals.present} hadir dari ${totals.scheduled} hari terjadwal`}
                    />
                    <StatCard
                        label="Keterlambatan"
                        value={totals.late}
                        icon={Clock3}
                        tone={totals.late > 0 ? 'warning' : 'neutral'}
                        hint={`Total ${formatMinutes(totals.late_minutes)}`}
                    />
                    <StatCard
                        label="Ketidakhadiran"
                        value={totals.absent}
                        icon={AlertTriangle}
                        tone={totals.absent > 0 ? 'danger' : 'neutral'}
                        hint={`${totals.exceptions} pengecualian`}
                    />
                    <StatCard
                        label="Waktu kerja"
                        value={formatMinutes(totals.worked_minutes)}
                        icon={TimerReset}
                        hint={`Lembur ${formatMinutes(totals.overtime_minutes)}`}
                    />
                </div>

                <div className="grid items-start gap-6 xl:grid-cols-[1.6fr_1fr]">
                    <SectionCard title="Tren harian" description="Hadir, telat, dan absen per hari pada periode ini.">
                        <BarTrend data={trend} height={190} showLegend />
                    </SectionCard>
                    <SectionCard title="Perlu perhatian" description="Karyawan dengan keterlambatan, absen, atau pengecualian tertinggi." bleed>
                        {attention.length === 0 ? (
                            <div className="p-5">
                                <EmptyState
                                    compact
                                    icon={AlertTriangle}
                                    title="Tidak ada perhatian khusus"
                                    description="Tidak ada keterlambatan atau absen pada periode ini."
                                />
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {attention.map((employee) => (
                                    <li key={employee.id} className="flex items-center justify-between gap-3 px-5 py-3">
                                        <PersonCell name={employee.name} detail={employee.employee_code} />
                                        <div className="text-right text-[11px]">
                                            <p className="text-warning font-semibold">{employee.late} telat</p>
                                            <p className="text-muted-foreground">
                                                {employee.absent} absen · {employee.exceptions} pengecualian
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>

                <SectionCard title="Ringkasan departemen" description="Tingkat kehadiran per unit kerja." bleed>
                    {departments.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                compact
                                icon={UsersRound}
                                title="Belum ada data departemen"
                                description="Data akan tampil setelah karyawan ditempatkan."
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {departments.map((department) => (
                                <div key={department.name} className="grid gap-3 px-5 py-3 sm:grid-cols-[1.4fr_1fr_auto] sm:items-center">
                                    <div>
                                        <p className="text-[13px] font-medium">{department.name}</p>
                                        <p className="text-muted-foreground text-[11px]">
                                            {department.employees} karyawan · {department.scheduled} hari terjadwal
                                        </p>
                                    </div>
                                    <MiniGauge value={department.attendance_rate} label="Kehadiran" tone={progressTone(department.attendance_rate)} />
                                    <div className="flex gap-2 sm:justify-end">
                                        <StatusBadge tone="success">{department.present} hadir</StatusBadge>
                                        <StatusBadge tone="warning">{department.late} telat</StatusBadge>
                                        <StatusBadge tone="danger">{department.absent} absen</StatusBadge>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </SectionCard>

                <SectionCard
                    title={`Rincian ${filtered.length} karyawan`}
                    description="Urutkan untuk menemukan pola keterlambatan atau ketidakhadiran."
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <TextInput
                                className="h-9 w-44"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Cari nama / kode"
                                aria-label="Cari karyawan pada laporan"
                            />
                            <NativeSelect
                                className="h-9 w-40"
                                value={sort}
                                onChange={(event) => setSort(event.target.value as typeof sort)}
                                aria-label="Urutkan laporan"
                            >
                                <option value="name">Urut nama</option>
                                <option value="late">Terbanyak telat</option>
                                <option value="absent">Terbanyak absen</option>
                                <option value="rate">Kehadiran terendah</option>
                            </NativeSelect>
                        </div>
                    }
                    bleed
                >
                    {filtered.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                compact
                                icon={CalendarRange}
                                title="Tidak ada karyawan yang cocok"
                                description="Ubah pencarian atau filter departemen."
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-[12px]">
                                <thead className="bg-muted/50 text-muted-foreground text-[10px] tracking-wide uppercase">
                                    <tr>
                                        <th className="px-4 py-2.5 font-semibold">Karyawan</th>
                                        <th className="px-3 py-2.5 text-right font-semibold">Jadwal</th>
                                        <th className="px-3 py-2.5 text-right font-semibold">Hadir</th>
                                        <th className="px-3 py-2.5 text-right font-semibold">Telat</th>
                                        <th className="px-3 py-2.5 text-right font-semibold">Absen</th>
                                        <th className="px-3 py-2.5 text-right font-semibold">Cuti</th>
                                        <th className="px-3 py-2.5 text-right font-semibold">Jam kerja</th>
                                        <th className="px-3 py-2.5 text-right font-semibold">Lembur</th>
                                        <th className="px-4 py-2.5 text-right font-semibold">Kehadiran</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {filtered.map((employee) => (
                                        <tr key={employee.id} className="hover:bg-muted/40">
                                            <td className="px-4 py-2.5">
                                                <PersonCell
                                                    name={employee.name}
                                                    detail={`${employee.employee_code} · ${employee.department ?? 'Tanpa departemen'}`}
                                                />
                                            </td>
                                            <td className="mono tabular px-3 py-2.5 text-right">{employee.scheduled}</td>
                                            <td className="mono tabular text-success px-3 py-2.5 text-right">{employee.present}</td>
                                            <td className="mono tabular text-warning px-3 py-2.5 text-right">{employee.late}</td>
                                            <td className="mono tabular text-danger px-3 py-2.5 text-right">{employee.absent}</td>
                                            <td className="mono tabular px-3 py-2.5 text-right">{employee.leave}</td>
                                            <td className="mono tabular px-3 py-2.5 text-right">{formatMinutes(employee.worked_minutes)}</td>
                                            <td className="mono tabular px-3 py-2.5 text-right">{formatMinutes(employee.overtime_minutes)}</td>
                                            <td className="px-4 py-2.5 text-right">
                                                <span
                                                    className={`mono tabular font-semibold ${employee.attendance_rate >= 90 ? 'text-success' : employee.attendance_rate >= 75 ? 'text-warning' : 'text-danger'}`}
                                                >
                                                    {percent(employee.attendance_rate, 1)}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="bg-muted/40 font-semibold">
                                    <tr>
                                        <td className="px-4 py-2.5">Total</td>
                                        <td className="mono tabular px-3 py-2.5 text-right">{totals.scheduled}</td>
                                        <td className="mono tabular px-3 py-2.5 text-right">{totals.present}</td>
                                        <td className="mono tabular px-3 py-2.5 text-right">{totals.late}</td>
                                        <td className="mono tabular px-3 py-2.5 text-right">{totals.absent}</td>
                                        <td className="mono tabular px-3 py-2.5 text-right">{totals.leave}</td>
                                        <td className="mono tabular px-3 py-2.5 text-right">{formatMinutes(totals.worked_minutes)}</td>
                                        <td className="mono tabular px-3 py-2.5 text-right">{formatMinutes(totals.overtime_minutes)}</td>
                                        <td className="mono tabular px-4 py-2.5 text-right">{percent(totals.attendance_rate, 1)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}
                </SectionCard>
            </PageShell>
        </AppLayout>
    );
}
