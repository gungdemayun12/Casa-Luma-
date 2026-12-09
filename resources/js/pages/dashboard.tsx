import { roleProfile } from '@/components/hadir/access';
import { BarTrend } from '@/components/hadir/charts';
import { EmptyState } from '@/components/hadir/empty-state';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { attendanceMeta, flagLabel, formatDateTime, formatMinutes, formatMonth, formatTime, formatWorkDate, trustMeta } from '@/lib/hadir';
import { SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Shift {
    name: string;
    start_time: string;
    end_time: string;
}
interface Schedule {
    id: number;
    work_date?: string;
    status: string;
    shift: Shift | null;
    location: { name: string } | null;
}
interface Day {
    id: number;
    status: string;
    first_in_at: string | null;
    last_out_at: string | null;
    late_minutes: number;
    trust_level: string;
}

interface WeekSummary {
    from: string;
    to: string;
    present: number;
    late: number;
    leave: number;
    overtime_minutes: number;
}

interface SystemHealth {
    queue_driver: string;
    pending_jobs: number | null;
    failed_jobs: number | null;
    device_anomalies: {
        revoked_last_24h: number;
        employees_with_three_or_more_active_devices: number;
    };
    recent_audit: { action: string; at: string | null; actor: null }[];
}

interface Props {
    viewer: 'employee' | 'manager' | 'hr' | 'super_admin' | 'auditor';
    today: string;
    companyTime: string;
    trendDays: number;
    stats: Record<string, number>;
    trend: { date: string; present: number; late: number; absent: number }[];
    shiftCoverage: { shift_id: number | null; shift: string; scheduled: number; attending: number; gap: number }[];
    periodReadiness: {
        incomplete_punches: number;
        pending_corrections: number;
        pending_leaves: number;
        locked: boolean;
    } | null;
    locationStatus: { active: number; without_coordinates: number; expired_qr_tokens: number } | null;
    payrollReadiness: { pending_runs: number } | null;
    systemHealth: SystemHealth | null;
    pending: { key: string; label: string; count: number; url: string }[];
    exceptions: {
        id: number;
        work_date: string;
        employee: { name: string; employee_code: string } | null;
        status: string;
        trust_level: string;
        flags: string[];
    }[];
    employeeToday: { schedule: Schedule | null; day: Day | null } | null;
    monthSummary: {
        period: string;
        present: number;
        late: number;
        absent: number;
        leave: number;
        overtime_minutes: number;
        worked_minutes: number;
    } | null;
    weekSummary: WeekSummary | null;
    latestPayslip: { period: string; url: string } | null;
    upcoming: Schedule[];
    punchState: { can_punch: boolean; next_type: 'in' | 'out' | null } | null;
    departments: { id: number; name: string; employees_count: number }[];
    currentLock: string | null;
}

export default function Dashboard(props: Props) {
    const { can, timezone, flash, auth } = usePage<SharedData>().props;
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [codesHidden, setCodesHidden] = useState(false);
    const refresh = () =>
        router.reload({
            onStart: () => {
                setLoading(true);
                setFailed(false);
            },
            onError: () => setFailed(true),
            onFinish: () => setLoading(false),
        });
    const employee = props.viewer === 'employee';
    const profile = roleProfile(auth?.user?.role ?? props.viewer);
    const schedule = props.employeeToday?.schedule;
    const day = props.employeeToday?.day;
    const pendingPermission: Record<string, string> = {
        correction: 'correction.view',
        leave: 'leave.view',
        overtime: 'overtime.view',
        shift_swap: 'shift_swap.view',
    };
    const stale = Date.now() - new Date(props.companyTime).getTime() > 300000;
    return (
        <AppLayout breadcrumbs={[{ title: 'Ringkasan', href: '/dashboard' }]}>
            <Head title="Ringkasan kehadiran" />
            <PageShell>
                <PageHeader
                    title={employee ? 'Kehadiran saya' : profile.dashboardTitle}
                    description={`${formatWorkDate(props.today, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })} · ${timezone}`}
                    actions={
                        <Button className="min-h-11" variant="outline" disabled={loading} onClick={refresh}>
                            {loading ? 'Memuat...' : 'Perbarui data'}
                        </Button>
                    }
                />
                <p className="text-muted-foreground text-sm" role="status">
                    {profile.label} · {profile.dashboardDescription}
                </p>
                <p className="text-muted-foreground text-sm" role="status">
                    Diperbarui {formatDateTime(props.companyTime)}
                    {stale ? ' · Data tertunda, perbarui sebelum mengambil keputusan' : ''}
                </p>
                {failed && (
                    <p role="alert" className="rounded-lg border p-4 text-sm">
                        Data gagal diperbarui. Periksa koneksi lalu tekan Perbarui data.
                    </p>
                )}
                {flash.recovery_codes?.length && !codesHidden ? (
                    <SectionCard
                        title="Simpan kode pemulihan"
                        description="Setiap kode hanya dapat digunakan sekali. Simpan secara pribadi sebelum menutup panel ini."
                    >
                        <ul className="grid gap-2 font-mono text-sm sm:grid-cols-2">
                            {flash.recovery_codes.map((code) => (
                                <li key={code}>{code}</li>
                            ))}
                        </ul>
                        <Button className="mt-4 min-h-11" variant="outline" onClick={() => setCodesHidden(true)}>
                            Saya sudah menyimpan kode
                        </Button>
                    </SectionCard>
                ) : null}
                {employee ? (
                    <>
                        <SectionCard
                            title="Shift hari ini"
                            actions={
                                props.punchState?.can_punch && (
                                    <Button className="min-h-12" asChild>
                                        <a href="/m" target="_blank" rel="noopener noreferrer">
                                            {props.punchState.next_type === 'out' ? 'Absen pulang' : 'Absen masuk'}
                                        </a>
                                    </Button>
                                )
                            }
                        >
                            {schedule ? (
                                <div className="space-y-4">
                                    <p className="text-3xl font-medium tabular-nums">
                                        {schedule.shift?.start_time.slice(0, 5)} – {schedule.shift?.end_time.slice(0, 5)}
                                    </p>
                                    <p>
                                        {schedule.shift?.name} · {schedule.location?.name ?? 'Lokasi belum ditetapkan'}
                                    </p>
                                    <StatusBadge tone={schedule.status === 'published' ? 'success' : 'neutral'}>
                                        {schedule.status === 'published' ? 'Jadwal terbit' : 'Jadwal draf'}
                                    </StatusBadge>
                                </div>
                            ) : (
                                <EmptyState title="Belum ada jadwal hari ini" description="Hubungi atasan jika Anda dijadwalkan bekerja hari ini." />
                            )}
                            {day && (
                                <div className="mt-5 flex flex-wrap items-center gap-4 border-t pt-5">
                                    <StatusBadge meta={attendanceMeta(day.status)} />
                                    <StatusBadge meta={trustMeta(day.trust_level)} />
                                    <p className="text-sm tabular-nums">
                                        Masuk {day.first_in_at ? formatTime(day.first_in_at) : 'belum tercatat'} · Pulang{' '}
                                        {day.last_out_at ? formatTime(day.last_out_at) : 'belum tercatat'}
                                    </p>
                                    <Link className="inline-flex min-h-11 items-center text-sm underline" href={`/attendance/${day.id}`}>
                                        Lihat detail
                                    </Link>
                                </div>
                            )}
                        </SectionCard>
                        {props.monthSummary && (
                            <SectionCard title={`Catatan ${formatMonth(props.monthSummary.period)}`}>
                                <dl className="grid grid-cols-2 gap-5 sm:grid-cols-3">
                                    {[
                                        ['Hari hadir (termasuk telat)', props.monthSummary.present],
                                        ['Hari telat', props.monthSummary.late],
                                        ['Hari absen', props.monthSummary.absent],
                                        ['Hari cuti', props.monthSummary.leave],
                                        ['Waktu kerja', formatMinutes(props.monthSummary.worked_minutes)],
                                        ['Lembur', formatMinutes(props.monthSummary.overtime_minutes)],
                                    ].map(([label, value]) => (
                                        <div key={label}>
                                            <dt className="text-muted-foreground text-sm">{label}</dt>
                                            <dd className="mt-1 text-2xl tabular-nums">{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                                <Link className="mt-4 inline-flex min-h-11 items-center text-sm underline" href="/attendance/mine">
                                    Lihat riwayat
                                </Link>
                            </SectionCard>
                        )}
                        {props.weekSummary && (
                            <SectionCard title="Ringkasan minggu ini">
                                <p className="text-muted-foreground text-sm">
                                    {formatWorkDate(props.weekSummary.from)} sampai {formatWorkDate(props.weekSummary.to)}
                                </p>
                                <dl className="mt-4 grid grid-cols-2 gap-5 sm:grid-cols-4">
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Hari hadir</dt>
                                        <dd className="mt-1 text-2xl tabular-nums">{props.weekSummary.present}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Hari telat</dt>
                                        <dd className="mt-1 text-2xl tabular-nums">{props.weekSummary.late}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Hari cuti</dt>
                                        <dd className="mt-1 text-2xl tabular-nums">{props.weekSummary.leave}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Lembur disetujui</dt>
                                        <dd className="mt-1 text-2xl tabular-nums">{formatMinutes(props.weekSummary.overtime_minutes)}</dd>
                                    </div>
                                </dl>
                            </SectionCard>
                        )}
                        <SectionCard title="Slip gaji terbaru">
                            {props.latestPayslip ? (
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <p>{formatMonth(props.latestPayslip.period)}</p>
                                    <a className="inline-flex min-h-11 items-center text-sm underline" href={props.latestPayslip.url}>
                                        Unduh slip PDF
                                    </a>
                                </div>
                            ) : (
                                <EmptyState
                                    compact
                                    title="Belum ada slip yang diterbitkan"
                                    description="Slip akan muncul setelah payroll disetujui."
                                />
                            )}
                        </SectionCard>
                        <SectionCard title="Jadwal tujuh hari ke depan">
                            {props.upcoming.length ? (
                                <ul className="divide-y">
                                    {props.upcoming.map((item) => (
                                        <li key={item.id} className="flex flex-wrap justify-between gap-3 py-3 text-sm">
                                            <span>{formatWorkDate(item.work_date)}</span>
                                            <span>
                                                {item.shift?.name} · {item.shift?.start_time.slice(0, 5)} – {item.shift?.end_time.slice(0, 5)}
                                            </span>
                                            <span className="text-muted-foreground">{item.status === 'published' ? 'Terbit' : 'Draf'}</span>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <EmptyState
                                    compact
                                    title="Belum ada jadwal berikutnya"
                                    description="Jadwal akan tampil setelah disusun oleh HR atau atasan."
                                />
                            )}
                        </SectionCard>
                    </>
                ) : (
                    <>
                        <SectionCard
                            title="Papan hari ini"
                            description={`${props.stats.scheduled} terjadwal · ${props.stats.headcount} karyawan aktif`}
                        >
                            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                                {['present', 'late', 'not_yet', 'absent', 'on_leave', 'day_off', 'off_schedule'].map((status) => (
                                    <Link
                                        key={status}
                                        href={
                                            status === 'not_yet'
                                                ? `/attendance/board?date=${props.today}`
                                                : `/attendance?date=${props.today}&status=${status}`
                                        }
                                        className="hover:bg-muted/50 focus-visible:ring-ring rounded-lg border p-4 focus-visible:ring-2"
                                    >
                                        <p className="text-muted-foreground text-sm">
                                            {status === 'not_yet' ? 'Belum absen' : attendanceMeta(status).label}
                                        </p>
                                        <p className="mt-2 text-3xl font-medium tabular-nums">{props.stats[status] ?? 0}</p>
                                    </Link>
                                ))}
                            </div>
                        </SectionCard>
                        {props.viewer === 'manager' && (
                            <SectionCard title="Cakupan shift hari ini">
                                {props.shiftCoverage.length ? (
                                    <ul className="divide-y">
                                        {props.shiftCoverage.map((item) => (
                                            <li key={item.shift_id ?? item.shift} className="flex flex-wrap justify-between gap-3 py-3 text-sm">
                                                <span>{item.shift}</span>
                                                <span className="tabular-nums">
                                                    {item.attending} dari {item.scheduled} hadir, selisih {item.gap}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <EmptyState
                                        compact
                                        title="Belum ada shift terbit"
                                        description="Cakupan dihitung dari jadwal tim yang diterbitkan."
                                    />
                                )}
                            </SectionCard>
                        )}
                        {props.viewer === 'hr' && props.periodReadiness && props.locationStatus && props.payrollReadiness && (
                            <SectionCard title="Kesiapan HR">
                                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                                    {[
                                        ['Punch belum lengkap', props.periodReadiness.incomplete_punches, `/attendance?trust=review`],
                                        ['Koreksi menunggu', props.periodReadiness.pending_corrections, `/corrections?status=pending`],
                                        ['Cuti menunggu', props.periodReadiness.pending_leaves, `/leave?status=pending`],
                                        ['Status periode', props.periodReadiness.locked ? 'Terkunci' : 'Terbuka', `/payroll`],
                                        ['Lokasi aktif', props.locationStatus.active, `/locations`],
                                        ['Lokasi tanpa koordinat', props.locationStatus.without_coordinates, `/locations`],
                                        ['QR kedaluwarsa', props.locationStatus.expired_qr_tokens, `/locations`],
                                        ['Payroll menunggu', props.payrollReadiness.pending_runs, `/payroll`],
                                    ].map(([label, value, href]) => (
                                        <Link
                                            key={String(label)}
                                            href={String(href)}
                                            className="hover:bg-muted/50 focus-visible:ring-ring rounded-lg border p-3 focus-visible:ring-2"
                                        >
                                            <p className="text-muted-foreground text-sm">{label}</p>
                                            <p className="mt-1 text-2xl font-medium tabular-nums">{value}</p>
                                        </Link>
                                    ))}
                                </div>
                            </SectionCard>
                        )}
                        {props.viewer === 'super_admin' && props.systemHealth && (
                            <SectionCard title="Kesehatan antrean dan sistem">
                                <dl className="grid grid-cols-2 gap-5 sm:grid-cols-3">
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Driver antrean</dt>
                                        <dd className="mt-1 text-lg">{props.systemHealth.queue_driver}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Pekerjaan menunggu</dt>
                                        <dd className="mt-1 text-2xl tabular-nums">{props.systemHealth.pending_jobs ?? 'Tidak tersedia'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Pekerjaan gagal</dt>
                                        <dd className="mt-1 text-2xl tabular-nums">{props.systemHealth.failed_jobs ?? 'Tidak tersedia'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Perangkat dicabut 24 jam</dt>
                                        <dd className="mt-1 text-2xl tabular-nums">{props.systemHealth.device_anomalies.revoked_last_24h}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground text-sm">Karyawan dengan 3+ perangkat</dt>
                                        <dd className="mt-1 text-2xl tabular-nums">
                                            {props.systemHealth.device_anomalies.employees_with_three_or_more_active_devices}
                                        </dd>
                                    </div>
                                </dl>
                                <div className="mt-5 border-t pt-4">
                                    <h3 className="font-medium">Audit terbaru</h3>
                                    {props.systemHealth.recent_audit.length ? (
                                        <ul className="mt-2 divide-y">
                                            {props.systemHealth.recent_audit.map((item, index) => (
                                                <li
                                                    key={`${item.action}-${item.at}-${index}`}
                                                    className="flex flex-wrap justify-between gap-2 py-2 text-sm"
                                                >
                                                    <span>{item.action}</span>
                                                    <span className="text-muted-foreground">
                                                        {item.at ? formatDateTime(item.at) : 'Waktu tidak tersedia'}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    ) : (
                                        <p className="text-muted-foreground mt-2 text-sm">Belum ada aktivitas audit.</p>
                                    )}
                                </div>
                            </SectionCard>
                        )}
                        <div className="grid items-start gap-6 xl:grid-cols-[2fr_1fr]">
                            <SectionCard title="Perlu diperiksa" description="Maksimal delapan pengecualian dari tujuh hari terakhir" bleed>
                                {props.exceptions.length ? (
                                    <div className="divide-y">
                                        {props.exceptions.map((item) => (
                                            <Link
                                                href={`/attendance/${item.id}`}
                                                key={item.id}
                                                className="hover:bg-muted/50 focus-visible:ring-ring flex flex-wrap items-center justify-between gap-3 p-5 focus-visible:ring-2"
                                            >
                                                <div>
                                                    <p className="font-medium">{item.employee?.name ?? 'Karyawan tidak tersedia'}</p>
                                                    <p className="text-muted-foreground text-sm">
                                                        {formatWorkDate(item.work_date)} · {item.employee?.employee_code}
                                                    </p>
                                                    <p className="text-muted-foreground mt-1 text-sm">{item.flags.map(flagLabel).join(', ')}</p>
                                                </div>
                                                <div className="flex flex-wrap gap-2">
                                                    <StatusBadge meta={attendanceMeta(item.status)} />
                                                    <StatusBadge meta={trustMeta(item.trust_level)} />
                                                </div>
                                            </Link>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="p-5">
                                        <EmptyState
                                            title="Tidak ada pengecualian tercatat"
                                            description="Hari dengan status bermasalah akan muncul di sini untuk diperiksa."
                                        />
                                    </div>
                                )}
                            </SectionCard>
                            <SectionCard
                                title={`Kehadiran ${props.trendDays} hari terakhir`}
                                description="Hadir tepat waktu, telat, dan absen berdasarkan catatan harian"
                            >
                                <BarTrend data={props.trend} height={160} showLegend />
                                <details className="mt-4 text-sm">
                                    <summary className="cursor-pointer py-3">Lihat angka per hari</summary>
                                    <ul className="space-y-2">
                                        {props.trend.map((item) => (
                                            <li key={item.date} className="tabular-nums">
                                                {formatWorkDate(item.date)}: {item.present} hadir, {item.late} telat, {item.absent} absen
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            </SectionCard>
                        </div>
                        {can['report.view'] && (
                            <SectionCard title="Periode terkunci terakhir">
                                <p>{props.currentLock ? formatMonth(props.currentLock) : 'Belum ada periode terkunci'}</p>
                                <Link className="mt-2 inline-flex min-h-11 items-center text-sm underline" href="/reports">
                                    Periksa laporan dan periode
                                </Link>
                            </SectionCard>
                        )}
                    </>
                )}
                <SectionCard title={employee ? 'Pengajuan saya yang menunggu' : 'Pengajuan menunggu keputusan'}>
                    {props.pending.filter((item) => can[pendingPermission[item.key]]).length ? (
                        <div className="divide-y">
                            {props.pending
                                .filter((item) => can[pendingPermission[item.key]])
                                .map((item) => (
                                    <Link
                                        key={item.key}
                                        href={`${item.url}?status=pending`}
                                        className="hover:text-primary focus-visible:ring-ring flex min-h-12 items-center justify-between gap-4 py-3 text-sm focus-visible:ring-2"
                                    >
                                        <span>{item.label}</span>
                                        <span className="font-medium tabular-nums">{item.count}</span>
                                    </Link>
                                ))}
                        </div>
                    ) : (
                        <p className="text-muted-foreground text-sm">Tidak ada akses pengajuan untuk akun ini.</p>
                    )}
                </SectionCard>
            </PageShell>
        </AppLayout>
    );
}
