import { EmptyState } from '@/components/hadir/empty-state';
import { PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import MobileLayout from '@/layouts/mobile-layout';
import { attendanceMeta, flagLabel, formatMinutes, formatMonth, formatTime, formatWorkDate, todayIso, trustMeta } from '@/lib/hadir';
import { cn } from '@/lib/utils';
import { Head, router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, Clock, Coffee, MapPin, TriangleAlert } from 'lucide-react';
import { useMemo, useState } from 'react';

interface HistoryPunch {
    type: string;
    punched_at: string | null;
    trust_level: string | null;
}

interface HistoryDay {
    id: number;
    work_date: string;
    status: string | null;
    status_label: string | null;
    first_in_at: string | null;
    last_out_at: string | null;
    late_minutes: number;
    worked_minutes: number;
    overtime_minutes: number;
    trust_level: string | null;
    flags: string[];
    shift: string | null;
    punches: HistoryPunch[];
}

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const STATUS_DOT: Record<string, string> = {
    present: 'bg-success',
    late: 'bg-warning',
    absent: 'bg-danger',
    on_leave: 'bg-info',
    holiday: 'bg-muted-foreground/40',
    day_off: 'bg-muted-foreground/30',
    off_schedule: 'bg-muted-foreground/30',
};

function shiftMonth(month: string, delta: number): string {
    const [year, value] = month.split('-').map(Number);
    const date = new Date(Date.UTC(year, value - 1 + delta, 1));
    return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`;
}

export default function MobileHistory({
    month,
    days,
    summary,
}: {
    month: string;
    days: HistoryDay[];
    summary: { present: number; late: number; absent: number; leave: number; worked_minutes: number; overtime_minutes: number };
}) {
    const [selectedDate, setSelectedDate] = useState<string | null>(days[0]?.work_date ?? null);
    const selected = days.find((day) => day.work_date === selectedDate) ?? null;
    const byDate = useMemo(() => new Map(days.map((day) => [day.work_date, day])), [days]);

    const [year, monthNumber] = month.split('-').map(Number);
    const firstDay = new Date(Date.UTC(year, monthNumber - 1, 1));
    const daysInMonth = new Date(Date.UTC(year, monthNumber, 0)).getUTCDate();
    const leading = (firstDay.getUTCDay() + 6) % 7;
    const cells: (string | null)[] = [
        ...Array.from({ length: leading }, () => null),
        ...Array.from({ length: daysInMonth }, (_, index) => `${month}-${String(index + 1).padStart(2, '0')}`),
    ];
    cells.push(...Array.from({ length: (7 - (cells.length % 7)) % 7 }, () => null));

    const goToMonth = (target: string) => {
        router.get('/m/history', { month: target }, { preserveScroll: true, preserveState: true });
    };

    const today = todayIso();

    return (
        <MobileLayout title="Riwayat">
            <Head title="Riwayat absensi" />
            <PageShell className="gap-4 px-0 pt-0 pb-0">
                <header>
                    <p className="text-muted-foreground text-[10px] font-semibold tracking-[0.2em] uppercase">Riwayat</p>
                    <h1 className="mt-1 text-[22px] leading-tight font-semibold tracking-tight">Kehadiran bulanan</h1>
                    <p className="text-muted-foreground mt-0.5 text-[12px]">Status harian, jam masuk dan pulang, serta menit telat.</p>
                </header>

                <div className="surface flex items-center justify-between gap-2 p-2">
                    <button
                        type="button"
                        onClick={() => goToMonth(shiftMonth(month, -1))}
                        className="hover:bg-accent flex size-10 items-center justify-center rounded-lg transition-colors"
                        aria-label="Bulan sebelumnya"
                    >
                        <ChevronLeft className="size-4" aria-hidden />
                    </button>
                    <p className="text-[14px] font-semibold">{formatMonth(month)}</p>
                    <button
                        type="button"
                        onClick={() => goToMonth(shiftMonth(month, 1))}
                        className="hover:bg-accent flex size-10 items-center justify-center rounded-lg transition-colors"
                        aria-label="Bulan berikutnya"
                    >
                        <ChevronRight className="size-4" aria-hidden />
                    </button>
                </div>

                <SectionCard className="p-4" bodyClassName="p-0">
                    <div className="grid grid-cols-7 gap-1">
                        {WEEKDAYS.map((label) => (
                            <p key={label} className="text-muted-foreground py-1 text-center text-[10px] font-semibold uppercase">
                                {label}
                            </p>
                        ))}
                        {cells.map((date, index) => {
                            if (!date) return <div key={`empty-${index}`} />;
                            const entry = byDate.get(date);
                            const meta = attendanceMeta(entry?.status);
                            const dayNumber = Number(date.slice(-2));
                            const isToday = date === today;
                            const isSelected = date === selectedDate;
                            return (
                                <button
                                    key={date}
                                    type="button"
                                    disabled={!entry}
                                    onClick={() => setSelectedDate(date)}
                                    aria-pressed={isSelected}
                                    aria-label={`${formatWorkDate(date, { day: 'numeric', month: 'long' })}${
                                        entry ? `, ${meta.label}` : ', tidak ada data'
                                    }`}
                                    className={cn(
                                        'relative flex aspect-square flex-col items-center justify-center rounded-lg border text-[12px] transition-colors',
                                        entry ? 'bg-card hover:bg-accent' : 'text-muted-foreground/40 cursor-default border-transparent',
                                        isSelected && 'border-primary bg-accent text-primary',
                                        !isSelected && isToday && 'border-primary/40',
                                    )}
                                >
                                    <span className={cn('mono tabular', isToday && 'font-semibold')}>{dayNumber}</span>
                                    {entry && (
                                        <span
                                            className={cn('mt-1 size-1.5 rounded-full', STATUS_DOT[entry.status ?? ''] ?? 'bg-muted-foreground/40')}
                                        />
                                    )}
                                </button>
                            );
                        })}
                    </div>

                    <div className="text-muted-foreground mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 border-t pt-3 text-[10px]">
                        {[
                            ['present', 'Hadir'],
                            ['late', 'Telat'],
                            ['absent', 'Absen'],
                            ['on_leave', 'Cuti'],
                        ].map(([status, label]) => (
                            <span key={status} className="inline-flex items-center gap-1">
                                <span className={cn('size-1.5 rounded-full', STATUS_DOT[status])} aria-hidden />
                                {label}
                            </span>
                        ))}
                        <span className="inline-flex items-center gap-1">
                            <span className="border-primary/50 size-2 rounded-sm border" aria-hidden />
                            Hari ini
                        </span>
                    </div>
                </SectionCard>

                {selected ? (
                    <SectionCard
                        title={formatWorkDate(selected.work_date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                        description={selected.shift ? `Shift ${selected.shift}` : 'Tanpa shift terjadwal'}
                        actions={<StatusBadge meta={attendanceMeta(selected.status)} />}
                    >
                        <div className="grid grid-cols-2 gap-2">
                            <DetailTile icon={Clock} label="Masuk" value={formatTime(selected.first_in_at)} />
                            <DetailTile icon={Clock} label="Pulang" value={formatTime(selected.last_out_at)} />
                            <DetailTile
                                icon={Coffee}
                                label="Telat"
                                value={formatMinutes(selected.late_minutes)}
                                tone={selected.late_minutes > 0 ? 'warning' : 'neutral'}
                            />
                            <DetailTile icon={Clock} label="Jam kerja" value={formatMinutes(selected.worked_minutes)} />
                        </div>

                        {selected.punches.length > 0 ? (
                            <ol className="mt-4 space-y-2">
                                {selected.punches.map((punch, index) => (
                                    <li
                                        key={`${punch.punched_at}-${index}`}
                                        className="bg-muted/30 flex items-center justify-between gap-3 rounded-lg border px-3 py-2"
                                    >
                                        <div className="flex items-center gap-2">
                                            <span
                                                className={cn(
                                                    'flex size-7 items-center justify-center rounded-full border text-[10px] font-semibold',
                                                    punch.type === 'in'
                                                        ? 'border-primary/20 bg-accent text-primary'
                                                        : 'bg-muted text-muted-foreground',
                                                )}
                                            >
                                                {punch.type === 'in' ? 'M' : 'P'}
                                            </span>
                                            <div>
                                                <p className="text-[12px] font-medium">{punch.type === 'in' ? 'Masuk' : 'Pulang'}</p>
                                                <p className="mono text-muted-foreground tabular text-[10px]">{formatTime(punch.punched_at)}</p>
                                            </div>
                                        </div>
                                        <StatusBadge meta={trustMeta(punch.trust_level)} />
                                    </li>
                                ))}
                            </ol>
                        ) : (
                            <p className="text-muted-foreground mt-4 text-[12px]">Tidak ada punch pada hari ini.</p>
                        )}

                        {selected.overtime_minutes > 0 && (
                            <p className="text-info mt-3 text-[12px] font-medium">Lembur tercatat {formatMinutes(selected.overtime_minutes)}.</p>
                        )}

                        {selected.flags.length > 0 && (
                            <div className="border-warning/30 bg-warning-soft text-warning mt-3 rounded-xl border p-3 text-[11px] leading-relaxed">
                                <p className="mb-1 flex items-center gap-1.5 font-semibold">
                                    <TriangleAlert className="size-3.5" aria-hidden /> Penanda tinjauan
                                </p>
                                <ul className="list-inside list-disc">
                                    {selected.flags.map((flag) => (
                                        <li key={flag}>{flagLabel(flag)}</li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </SectionCard>
                ) : (
                    <EmptyState
                        icon={CalendarDays}
                        title="Belum ada data bulan ini"
                        description="Pilih bulan lain atau mulai absen dari beranda. Hari tanpa jadwal tidak dihitung sebagai absen."
                        compact
                    />
                )}

                <section className="grid grid-cols-2 gap-2">
                    <SummaryTile label="Hadir" value={summary.present} />
                    <SummaryTile label="Telat" value={summary.late} tone={summary.late > 0 ? 'text-warning' : undefined} />
                    <SummaryTile label="Cuti" value={summary.leave} tone="text-info" />
                    <SummaryTile label="Absen" value={summary.absent} tone={summary.absent > 0 ? 'text-danger' : undefined} />
                    <SummaryTile label="Jam kerja" value={formatMinutes(summary.worked_minutes)} />
                    <SummaryTile label="Lembur" value={formatMinutes(summary.overtime_minutes)} />
                </section>

                <SectionCard title="Hari tercatat" description={`${days.length} hari pada ${formatMonth(month)}.`} bleed>
                    {days.length === 0 ? (
                        <p className="text-muted-foreground px-5 py-8 text-center text-[12px]">Tidak ada hari tercatat.</p>
                    ) : (
                        <ul className="divide-y">
                            {days.map((day) => (
                                <li key={day.id}>
                                    <button
                                        type="button"
                                        onClick={() => setSelectedDate(day.work_date)}
                                        className={cn(
                                            'hover:bg-accent/40 flex w-full items-center justify-between gap-3 px-4 py-3 text-left transition-colors',
                                            day.work_date === selectedDate && 'bg-accent/30',
                                        )}
                                    >
                                        <div className="min-w-0">
                                            <p className="text-[12px] font-medium">
                                                {formatWorkDate(day.work_date, { weekday: 'short', day: 'numeric', month: 'short' })}
                                            </p>
                                            <p className="text-muted-foreground mono tabular text-[10px]">
                                                {formatTime(day.first_in_at)} – {formatTime(day.last_out_at)}
                                                {day.shift ? ` · ${day.shift}` : ''}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            {day.late_minutes > 0 && (
                                                <span className="text-warning mono text-[10px]">+{formatMinutes(day.late_minutes)}</span>
                                            )}
                                            <StatusBadge meta={attendanceMeta(day.status)} />
                                        </div>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <p className="text-muted-foreground flex items-start gap-1.5 px-1 text-[10px] leading-relaxed">
                    <MapPin className="mt-0.5 size-3 shrink-0" aria-hidden />
                    Data mengikuti tanggal kerja, bukan tanggal kalender perangkat. Shift lintas tengah malam tetap dihitung pada hari mulainya.
                </p>
            </PageShell>
        </MobileLayout>
    );
}

function DetailTile({ icon: Icon, label, value, tone }: { icon: typeof Clock; label: string; value: string; tone?: 'warning' | 'neutral' }) {
    return (
        <div className={cn('rounded-lg border p-2.5', tone === 'warning' ? 'border-warning/30 bg-warning-soft' : 'bg-muted/30')}>
            <p className="text-muted-foreground flex items-center gap-1 text-[10px] tracking-wide uppercase">
                <Icon className="size-3" aria-hidden /> {label}
            </p>
            <p className={cn('mono tabular mt-0.5 text-[14px] font-semibold', tone === 'warning' && 'text-warning')}>{value}</p>
        </div>
    );
}

function SummaryTile({ label, value, tone }: { label: string; value: number | string; tone?: string }) {
    return (
        <div className="surface p-3.5">
            <p className="text-muted-foreground text-[10px] font-medium tracking-wide">{label}</p>
            <p className={cn('mono tabular mt-1 text-[19px] leading-none font-semibold', tone ?? 'text-foreground')}>{value}</p>
        </div>
    );
}
