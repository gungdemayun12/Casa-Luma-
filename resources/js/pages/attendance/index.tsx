import { EmptyState } from '@/components/hadir/empty-state';
import { FilterBar, FilterField, NativeSelect, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { Pagination } from '@/components/hadir/pagination';
import { PersonCell } from '@/components/hadir/person';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { attendanceMeta, flagLabel, formatMinutes, formatTime, formatWorkDate, trustMeta } from '@/lib/hadir';
import { Paginator } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CalendarRange, ClipboardList, Clock3, TimerReset } from 'lucide-react';
import { FormEvent } from 'react';

interface Option {
    id: number;
    name: string;
}

interface Day {
    id: number;
    work_date: string;
    status: string;
    status_label: string;
    status_tone: string;
    employee: { id: number; name: string; employee_code: string; department: { id: number; name: string } | null } | null;
    first_in_at: string | null;
    last_out_at: string | null;
    late_minutes: number;
    early_leave_minutes: number;
    worked_minutes: number;
    overtime_minutes: number;
    trust_level: string;
    flags: string[];
    is_exception: boolean;
    shift: { id: number; name: string; color: string; start_time: string; end_time: string } | null;
    punches_count: number | null;
}

interface Props {
    days: Paginator<Day>;
    filters: { from: string; to: string; department: string | null; status: string; trust: string; search: string };
    summary: {
        total: number;
        counts: Record<string, number>;
        late_minutes: number;
        overtime_minutes: number;
        worked_minutes: number;
        exceptions: number;
        unreviewed: number;
    };
    departments: Option[];
    statuses: { value: string; label: string; tone: string }[];
    canReview: boolean;
    canExport: boolean;
}

export default function AttendanceIndex({ days, filters, summary, departments, statuses, canReview, canExport }: Props) {
    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const params: Record<string, string> = {};
        data.forEach((value, key) => {
            const text = String(value);
            if (text) params[key] = text;
        });
        router.get('/attendance', params, { preserveState: true, preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Absensi', href: '/attendance' }]}>
            <Head title="Absensi" />
            <PageShell wide>
                <PageHeader
                    eyebrow="Operasional"
                    title="Catatan absensi"
                    description="Tinjau kehadiran harian, keterlambatan, jam kerja, dan tingkat kepercayaan punch."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button className="min-h-11" variant="outline" asChild>
                                <Link href="/attendance/board">
                                    <ClipboardList /> Papan hari ini
                                </Link>
                            </Button>
                            {canExport && (
                                <Button className="min-h-11" variant="outline" asChild>
                                    <Link href={`/reports?month=${filters.from.slice(0, 7)}`}>Buka laporan</Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Hari tercatat" value={summary.total.toLocaleString('id-ID')} icon={CalendarRange} hint="Sesuai filter aktif" />
                    <StatCard
                        label="Perlu tinjauan"
                        value={summary.exceptions.toLocaleString('id-ID')}
                        icon={AlertTriangle}
                        tone={summary.exceptions > 0 ? 'warning' : 'success'}
                        hint="Pengecualian absensi"
                    />
                    <StatCard
                        label="Belum direview"
                        value={summary.unreviewed.toLocaleString('id-ID')}
                        icon={ClipboardList}
                        tone={summary.unreviewed > 0 ? 'warning' : 'neutral'}
                        hint={canReview ? 'Dapat Anda verifikasi' : 'Menunggu HR'}
                    />
                    <StatCard
                        label="Total keterlambatan"
                        value={formatMinutes(summary.late_minutes)}
                        icon={Clock3}
                        tone="warning"
                        hint={`Lembur ${formatMinutes(summary.overtime_minutes)}`}
                    />
                </div>

                <SectionCard title="Sebaran status" description="Distribusi status pada rentang tanggal terpilih.">
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
                        {statuses.map((status) => (
                            <Link
                                key={status.value}
                                href={`/attendance?from=${filters.from}&to=${filters.to}&status=${status.value}`}
                                className="surface-flat hover:bg-muted/50 focus-visible:ring-ring p-3 transition-colors focus-visible:ring-2"
                            >
                                <p className="text-muted-foreground text-[11px]">{status.label}</p>
                                <p className="mono tabular mt-1.5 text-xl font-semibold">{summary.counts[status.value] ?? 0}</p>
                            </Link>
                        ))}
                    </div>
                </SectionCard>

                <FilterBar onSubmit={applyFilters} onReset={() => router.get('/attendance', {}, { preserveState: true, preserveScroll: true })}>
                    <FilterField label="Dari" htmlFor="attendance-from">
                        <TextInput id="attendance-from" type="date" name="from" defaultValue={filters.from} />
                    </FilterField>
                    <FilterField label="Sampai" htmlFor="attendance-to">
                        <TextInput id="attendance-to" type="date" name="to" defaultValue={filters.to} />
                    </FilterField>
                    <FilterField label="Departemen" htmlFor="attendance-department">
                        <NativeSelect id="attendance-department" name="department" defaultValue={filters.department ?? ''}>
                            <option value="">Semua departemen</option>
                            {departments.map((department) => (
                                <option key={department.id} value={department.id}>
                                    {department.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Status" htmlFor="attendance-status">
                        <NativeSelect id="attendance-status" name="status" defaultValue={filters.status}>
                            <option value="">Semua status</option>
                            {statuses.map((status) => (
                                <option key={status.value} value={status.value}>
                                    {status.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Trust" htmlFor="attendance-trust">
                        <NativeSelect id="attendance-trust" name="trust" defaultValue={filters.trust}>
                            <option value="">Semua tingkat</option>
                            <option value="verified">Terverifikasi</option>
                            <option value="review">Perlu tinjauan</option>
                            <option value="blocked">Diblokir</option>
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Cari karyawan" htmlFor="attendance-search">
                        <TextInput id="attendance-search" name="search" defaultValue={filters.search} placeholder="Nama atau kode" />
                    </FilterField>
                </FilterBar>

                <SectionCard title={`${days.total.toLocaleString('id-ID')} catatan absensi`} bleed>
                    {days.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={CalendarRange}
                                title="Tidak ada catatan pada filter ini"
                                description="Ubah rentang tanggal, status, atau kata kunci. Data absensi terbentuk dari punch dan jadwal."
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {days.data.map((day) => (
                                <Link
                                    key={day.id}
                                    href={`/attendance/${day.id}`}
                                    className="hover:bg-muted/50 focus-visible:ring-ring grid gap-3 px-5 py-3.5 transition-colors focus-visible:ring-2 md:grid-cols-[1.6fr_1fr_1.2fr_auto] md:items-center"
                                >
                                    <PersonCell
                                        name={day.employee?.name ?? 'Karyawan'}
                                        detail={`${day.employee?.employee_code ?? '—'} · ${day.employee?.department?.name ?? 'Tanpa departemen'}`}
                                    />
                                    <div>
                                        <p className="text-[13px] font-medium">
                                            {formatWorkDate(day.work_date, { weekday: 'short', day: 'numeric', month: 'short' })}
                                        </p>
                                        <p className="text-muted-foreground text-[11px]">
                                            {day.shift ? `${day.shift.name} · ${day.shift.start_time}–${day.shift.end_time}` : 'Tanpa jadwal'}
                                        </p>
                                    </div>
                                    <div className="text-[12px]">
                                        <p className="mono tabular">
                                            {day.first_in_at ? formatTime(day.first_in_at) : '—'} <span className="text-muted-foreground">→</span>{' '}
                                            {day.last_out_at ? formatTime(day.last_out_at) : '—'}
                                        </p>
                                        <p className="text-muted-foreground mt-0.5">
                                            {formatMinutes(day.worked_minutes)} kerja
                                            {day.late_minutes > 0 ? ` · telat ${formatMinutes(day.late_minutes)}` : ''}
                                            {day.overtime_minutes > 0 ? ` · lembur ${formatMinutes(day.overtime_minutes)}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5 md:justify-end">
                                        <StatusBadge meta={attendanceMeta(day.status)} />
                                        <StatusBadge meta={trustMeta(day.trust_level)} />
                                        {day.flags.length > 0 && (
                                            <span
                                                className="border-warning/30 bg-warning-soft text-warning rounded-full border px-2 py-1 text-[10px] font-semibold"
                                                title={day.flags.map(flagLabel).join(', ')}
                                            >
                                                {day.flags.length} flag
                                            </span>
                                        )}
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}
                    <Pagination paginator={days} label="catatan" />
                </SectionCard>

                <div className="text-muted-foreground flex flex-wrap items-center gap-4 text-[11px]">
                    <span className="inline-flex items-center gap-1.5">
                        <TimerReset className="size-3.5" /> Jam kerja bersih setelah istirahat dan koreksi yang disetujui.
                    </span>
                </div>
            </PageShell>
        </AppLayout>
    );
}
