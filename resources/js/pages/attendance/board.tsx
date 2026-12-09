import { EmptyState } from '@/components/hadir/empty-state';
import { FilterBar, FilterField, NativeSelect, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { PersonAvatar } from '@/components/hadir/person';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { attendanceMeta, formatMinutes, formatTime, formatWorkDate, trustMeta } from '@/lib/hadir';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, ClipboardList, Clock3, LogIn, LogOut, UserRoundCheck, UserRoundX, UsersRound } from 'lucide-react';
import { FormEvent } from 'react';

interface Option {
    id: number;
    name: string;
}

interface Row {
    employee: { id: number; name: string; employee_code: string };
    department: { id: number; name: string } | null;
    schedule: {
        id: number;
        status: string;
        shift: { id: number; name: string; color: string; start_time: string; end_time: string } | null;
        location: { id: number; name: string } | null;
    } | null;
    day: {
        id: number;
        status: string;
        first_in_at: string | null;
        last_out_at: string | null;
        late_minutes: number;
        worked_minutes: number;
        trust_level: string;
        flags: string[];
        punches_count: number | null;
    } | null;
}

interface Props {
    date: string;
    rows: Row[];
    counts: { total: number; present: number; late: number; absent: number; on_leave: number; not_yet: number };
    departments: Option[];
    filters: { department: string | null; search?: string; status?: string };
    canReview: boolean;
}

export default function AttendanceBoard({ date, rows, counts, departments, filters, canReview }: Props) {
    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const params: Record<string, string> = { date: String(data.get('date') ?? date) };
        const department = String(data.get('department') ?? '');
        const search = String(data.get('search') ?? '').trim();
        const status = String(data.get('status') ?? '');
        if (department) params.department = department;
        if (search) params.search = search;
        if (status) params.status = status;
        router.get('/attendance/board', params, { preserveState: true, preserveScroll: true });
    };

    const stepDate = (offset: number) => {
        const next = new Date(`${date}T12:00:00Z`);
        next.setUTCDate(next.getUTCDate() + offset);
        router.get('/attendance/board', { ...(filters.department ? { department: filters.department } : {}), date: next.toISOString().slice(0, 10) });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Absensi', href: '/attendance' },
                { title: 'Papan kehadiran', href: '/attendance/board' },
            ]}
        >
            <Head title="Papan kehadiran" />
            <PageShell wide>
                <PageHeader
                    eyebrow="Operasional"
                    title="Papan kehadiran"
                    description="Pantau siapa yang sudah masuk, terlambat, cuti, atau belum absen pada tanggal tertentu."
                    actions={
                        <div className="flex items-center gap-1">
                            <Button className="min-h-11" variant="outline" onClick={() => stepDate(-1)}>
                                Hari sebelumnya
                            </Button>
                            <Button className="min-h-11" variant="outline" onClick={() => stepDate(1)}>
                                Hari berikutnya
                            </Button>
                        </div>
                    }
                />

                <div className="flex flex-wrap items-baseline gap-3">
                    <p className="text-lg font-semibold">
                        {formatWorkDate(date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                    </p>
                    <Link href="/attendance" className="text-primary inline-flex min-h-9 items-center gap-1.5 text-[12px] font-medium underline">
                        <ClipboardList className="size-3.5" /> Lihat catatan rinci
                    </Link>
                </div>

                <div className="grid gap-4 sm:grid-cols-3 xl:grid-cols-6">
                    <StatCard label="Karyawan" value={counts.total} icon={UsersRound} hint="Aktif hari ini" />
                    <StatCard label="Hadir" value={counts.present} icon={UserRoundCheck} tone="success" hint="Termasuk telat" />
                    <StatCard label="Telat" value={counts.late} icon={Clock3} tone="warning" hint="Melewati toleransi" />
                    <StatCard label="Absen" value={counts.absent} icon={UserRoundX} tone="danger" hint="Tanpa punch" />
                    <StatCard label="Cuti" value={counts.on_leave} icon={CalendarDays} tone="info" hint="Cuti disetujui" />
                    <StatCard label="Belum absen" value={counts.not_yet} icon={LogIn} tone="neutral" hint="Terjadwal, belum punch" />
                </div>

                <FilterBar onSubmit={applyFilters} onReset={() => router.get('/attendance/board', { date }, { preserveState: true })}>
                    <FilterField label="Tanggal" htmlFor="board-date">
                        <TextInput id="board-date" type="date" name="date" defaultValue={date} />
                    </FilterField>
                    <FilterField label="Departemen" htmlFor="board-department">
                        <NativeSelect id="board-department" name="department" defaultValue={filters.department ?? ''}>
                            <option value="">Semua departemen</option>
                            {departments.map((department) => (
                                <option key={department.id} value={department.id}>
                                    {department.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Status / risiko" htmlFor="board-status">
                        <NativeSelect id="board-status" name="status" defaultValue={filters.status ?? ''}>
                            <option value="">Semua</option>
                            <option value="not_yet">Belum absen</option>
                            <option value="blocked">Risiko diblokir</option>
                            <option value="review">Perlu tinjauan</option>
                            <option value="late">Telat</option>
                            <option value="present">Hadir</option>
                            <option value="absent">Absen</option>
                            <option value="on_leave">Cuti</option>
                        </NativeSelect>
                    </FilterField>
                    <FilterField label="Cari karyawan" htmlFor="board-search">
                        <TextInput id="board-search" name="search" defaultValue={filters.search ?? ''} placeholder="Nama atau kode" />
                    </FilterField>
                </FilterBar>

                {rows.length === 0 ? (
                    <EmptyState
                        icon={UsersRound}
                        title="Tidak ada karyawan"
                        description="Ubah departemen atau tanggal untuk melihat papan kehadiran."
                    />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                        {rows.map((row) => {
                            const day = row.day;
                            const status = day?.status ?? (row.schedule ? 'not_yet' : 'off_schedule');
                            const meta =
                                status === 'not_yet'
                                    ? { label: 'Belum absen', tone: 'warning' as const }
                                    : status === 'off_schedule'
                                      ? { label: 'Tidak terjadwal', tone: 'neutral' as const }
                                      : attendanceMeta(status);
                            const onTime = day?.status === 'present';
                            return (
                                <section key={row.employee.id} className="surface p-4">
                                    <div className="flex items-start gap-3">
                                        <PersonAvatar name={row.employee.name} size="md" />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-[13px] font-semibold">{row.employee.name}</p>
                                            <p className="mono text-muted-foreground truncate text-[10px]">
                                                {row.employee.employee_code} · {row.department?.name ?? 'Tanpa departemen'}
                                            </p>
                                        </div>
                                        <StatusBadge meta={meta} />
                                    </div>

                                    <div className="mt-3 flex flex-wrap items-center gap-2 text-[11px]">
                                        {row.schedule?.shift ? (
                                            <span className="inline-flex items-center gap-1.5">
                                                <span
                                                    className="size-2 rounded-full"
                                                    style={{ backgroundColor: row.schedule.shift.color }}
                                                    aria-hidden
                                                />
                                                <span className="mono tabular">
                                                    {row.schedule.shift.start_time}–{row.schedule.shift.end_time}
                                                </span>
                                                <span className="text-muted-foreground">· {row.schedule.shift.name}</span>
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground">Tidak ada jadwal</span>
                                        )}
                                        {row.schedule?.location && <span className="text-muted-foreground">· {row.schedule.location.name}</span>}
                                    </div>

                                    <div className="mt-3 grid grid-cols-2 gap-3 border-t pt-3">
                                        <div className="flex items-center gap-2">
                                            <LogIn className={onTime ? 'text-success size-3.5' : 'text-muted-foreground size-3.5'} aria-hidden />
                                            <div>
                                                <p className="text-muted-foreground text-[10px]">Masuk</p>
                                                <p className="mono tabular text-[13px] font-semibold">
                                                    {day?.first_in_at ? formatTime(day.first_in_at) : '—'}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <LogOut className="text-muted-foreground size-3.5" aria-hidden />
                                            <div>
                                                <p className="text-muted-foreground text-[10px]">Pulang</p>
                                                <p className="mono tabular text-[13px] font-semibold">
                                                    {day?.last_out_at ? formatTime(day.last_out_at) : '—'}
                                                </p>
                                            </div>
                                        </div>
                                    </div>

                                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                                        <span className="text-muted-foreground">
                                            {day
                                                ? `${formatMinutes(day.worked_minutes)} kerja${day.late_minutes > 0 ? ` · telat ${formatMinutes(day.late_minutes)}` : ''}`
                                                : 'Belum ada catatan'}
                                        </span>
                                        <div className="flex items-center gap-1.5">
                                            {day && <StatusBadge meta={trustMeta(day.trust_level)} />}
                                            {day && (
                                                <Button size="sm" variant="ghost" asChild>
                                                    <Link href={`/attendance/${day.id}`}>Detail</Link>
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                    {canReview && day && day.trust_level === 'review' && (
                                        <p className="border-warning/25 bg-warning-soft text-warning mt-2 rounded-lg border px-2 py-1.5 text-[10px]">
                                            Punch perlu ditinjau sebelum dikunci.
                                        </p>
                                    )}
                                </section>
                            );
                        })}
                    </div>
                )}
            </PageShell>
        </AppLayout>
    );
}
