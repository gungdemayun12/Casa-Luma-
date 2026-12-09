import { EmptyState } from '@/components/hadir/empty-state';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { Pagination } from '@/components/hadir/pagination';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { attendanceMeta, flagLabel, formatMinutes, formatTime, formatWorkDate, trustMeta } from '@/lib/hadir';
import { Paginator } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CalendarCheck, CalendarDays, Clock3, Fingerprint, TimerReset } from 'lucide-react';

interface Day {
    id: number;
    work_date: string;
    status: string;
    status_label: string;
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

export default function AttendanceMine({ days, employee }: { days: Paginator<Day>; employee: { id: number; name: string; employee_code: string } }) {
    const totals = days.data.reduce(
        (accumulator, day) => {
            if (day.status === 'present' || day.status === 'late') accumulator.present += 1;
            if (day.status === 'late') accumulator.late += 1;
            if (day.status === 'absent') accumulator.absent += 1;
            accumulator.worked += day.worked_minutes;
            accumulator.overtime += day.overtime_minutes;
            return accumulator;
        },
        { present: 0, late: 0, absent: 0, worked: 0, overtime: 0 },
    );

    return (
        <AppLayout breadcrumbs={[{ title: 'Absensi saya', href: '/attendance/mine' }]}>
            <Head title="Absensi saya" />
            <PageShell>
                <PageHeader
                    eyebrow={employee.employee_code}
                    title="Absensi saya"
                    description="Riwayat kehadiran pribadi, termasuk punch, keterlambatan, dan catatan risiko."
                    actions={
                        <Button className="min-h-11" asChild>
                            <a href="/m" target="_blank" rel="noopener noreferrer">
                                <Fingerprint /> Buka mode absen
                            </a>
                        </Button>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Hadir (halaman ini)"
                        value={totals.present}
                        icon={CalendarCheck}
                        tone="success"
                        hint={`${days.total} hari total tercatat`}
                    />
                    <StatCard label="Telat" value={totals.late} icon={Clock3} tone="warning" hint="Melewati toleransi shift" />
                    <StatCard label="Tidak hadir" value={totals.absent} icon={CalendarDays} tone="danger" hint="Tanpa punch dan tanpa cuti" />
                    <StatCard
                        label="Jam kerja"
                        value={formatMinutes(totals.worked)}
                        icon={TimerReset}
                        hint={`Lembur ${formatMinutes(totals.overtime)}`}
                    />
                </div>

                <SectionCard title="Riwayat absensi" description="Diurutkan dari tanggal terbaru." bleed>
                    {days.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={CalendarDays}
                                title="Belum ada riwayat absensi"
                                description="Punch yang Anda lakukan akan muncul di sini beserta status kehadirannya."
                                action={
                                    <Button asChild>
                                        <a href="/m" target="_blank" rel="noopener noreferrer">
                                            Absen sekarang
                                        </a>
                                    </Button>
                                }
                            />
                        </div>
                    ) : (
                        <ul className="divide-y">
                            {days.data.map((day) => (
                                <li key={day.id} className="px-5 py-4">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="font-medium">
                                                {formatWorkDate(day.work_date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                                            </p>
                                            <p className="text-muted-foreground mt-0.5 text-[12px]">
                                                {day.shift ? `${day.shift.name} · ${day.shift.start_time}–${day.shift.end_time}` : 'Tanpa jadwal'}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <StatusBadge meta={attendanceMeta(day.status)} />
                                            <StatusBadge meta={trustMeta(day.trust_level)} />
                                        </div>
                                    </div>
                                    <div className="mt-3 grid grid-cols-2 gap-3 text-[12px] sm:grid-cols-4">
                                        <div>
                                            <p className="text-muted-foreground text-[10px]">Masuk</p>
                                            <p className="mono tabular mt-0.5 font-semibold">{day.first_in_at ? formatTime(day.first_in_at) : '—'}</p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground text-[10px]">Pulang</p>
                                            <p className="mono tabular mt-0.5 font-semibold">{day.last_out_at ? formatTime(day.last_out_at) : '—'}</p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground text-[10px]">Jam kerja</p>
                                            <p className="mono tabular mt-0.5 font-semibold">{formatMinutes(day.worked_minutes)}</p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground text-[10px]">Lembur</p>
                                            <p className="mono tabular mt-0.5 font-semibold">{formatMinutes(day.overtime_minutes)}</p>
                                        </div>
                                    </div>
                                    <div className="mt-2 flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap gap-1.5">
                                            {day.late_minutes > 0 && (
                                                <StatusBadge tone="warning">Telat {formatMinutes(day.late_minutes)}</StatusBadge>
                                            )}
                                            {day.flags.map((flag) => (
                                                <StatusBadge key={flag} tone="warning">
                                                    {flagLabel(flag)}
                                                </StatusBadge>
                                            ))}
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <span className="text-muted-foreground text-[11px]">{day.punches_count ?? 0} punch</span>
                                            <Button size="sm" variant="ghost" asChild>
                                                <Link href={`/attendance/${day.id}`}>Lihat detail</Link>
                                            </Button>
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination paginator={days} label="hari" />
                </SectionCard>
            </PageShell>
        </AppLayout>
    );
}
