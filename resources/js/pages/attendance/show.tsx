import { ActionDialog } from '@/components/hadir/action-dialog';
import { InlineAlert } from '@/components/hadir/filters';
import { KeyValue, KeyValueList, RiskFlags } from '@/components/hadir/key-value';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { TimeRail } from '@/components/hadir/time-rail';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import {
    attendanceMeta,
    flagLabel,
    formatDate,
    formatDateTime,
    formatMinutes,
    formatTime,
    formatWorkDate,
    requestMeta,
    trustMeta,
} from '@/lib/hadir';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, Clock3, MapPin, RefreshCcw, ShieldCheck, TimerReset } from 'lucide-react';
import { useState } from 'react';

interface Punch {
    id: number;
    type: string;
    punched_at: string;
    latitude: number | null;
    longitude: number | null;
    accuracy_m: number | null;
    distance_m: number | null;
    trust_level: string;
    risk_flags: string[];
    status: string;
    source: string;
    selfie_url: string | null;
}

interface Adjustment {
    id: number;
    field: string;
    before_value: string | null;
    after_value: string | null;
    note: string | null;
}

interface Correction {
    id: number;
    type: string;
    status: string;
    reason: string;
    requested_in_at: string | null;
    requested_out_at: string | null;
    approver: { id: number; name: string } | null;
}

interface Day {
    id: number;
    work_date: string;
    status: string;
    status_label: string;
    employee: {
        id: number;
        name: string;
        employee_code: string;
        department: { id: number; name: string } | null;
        position: { id: number; name: string } | null;
        work_location: { id: number; name: string; latitude: number | null; longitude: number | null; radius_m: number; mode: string } | null;
    };
    first_in_at: string | null;
    last_out_at: string | null;
    late_minutes: number;
    early_leave_minutes: number;
    worked_minutes: number;
    overtime_minutes: number;
    break_minutes: number;
    trust_level: string;
    flags: string[];
    reviewed_at: string | null;
    review_note: string | null;
    is_exception: boolean;
    schedule: {
        id: number;
        status: string;
        shift: {
            id: number;
            name: string;
            color: string;
            start_time: string;
            end_time: string;
            break_minutes: number;
            late_tolerance_minutes: number;
            early_leave_tolerance_minutes: number;
        } | null;
        location: { id: number; name: string } | null;
    } | null;
    punches: Punch[];
    adjustments: Adjustment[];
    corrections: Correction[];
}

const FIELD_LABELS: Record<string, string> = {
    first_in_at: 'Jam masuk',
    last_out_at: 'Jam pulang',
    break_minutes: 'Istirahat',
    status: 'Status',
};

export default function AttendanceShow({ day, canReview, canCorrect }: { day: Day; canReview: boolean; canCorrect: boolean }) {
    const [reviewOpen, setReviewOpen] = useState(false);
    const [reviewAction, setReviewAction] = useState<'verify' | 'flag'>('verify');
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);

    const review = (action: 'verify' | 'flag') => {
        setReviewAction(action);
        setNote('');
        setReviewOpen(true);
    };

    const submitReview = () => {
        setProcessing(true);
        router.post(
            `/attendance/${day.id}/review`,
            { action: reviewAction, note },
            {
                preserveScroll: true,
                onSuccess: () => setReviewOpen(false),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const recalculate = () => {
        router.post(`/attendance/${day.id}/recalculate`, {}, { preserveScroll: true });
    };

    const location = day.employee.work_location;
    const schedule = day.schedule;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Absensi', href: '/attendance' },
                { title: formatWorkDate(day.work_date), href: `/attendance/${day.id}` },
            ]}
        >
            <Head title={`Absensi ${day.employee.name}`} />
            <PageShell>
                <PageHeader
                    eyebrow={formatWorkDate(day.work_date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                    title={day.employee.name}
                    description={`${day.employee.employee_code} · ${day.employee.department?.name ?? 'Tanpa departemen'} · ${day.employee.position?.name ?? 'Tanpa jabatan'}`}
                    actions={
                        canReview && (
                            <>
                                <Button className="min-h-11" variant="outline" onClick={recalculate}>
                                    <RefreshCcw /> Hitung ulang
                                </Button>
                                <Button className="min-h-11" variant="outline" onClick={() => review('flag')}>
                                    <AlertTriangle /> Tandai tinjau
                                </Button>
                                <Button className="min-h-11" onClick={() => review('verify')}>
                                    <ShieldCheck /> Verifikasi
                                </Button>
                            </>
                        )
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge meta={attendanceMeta(day.status)} />
                    <StatusBadge meta={trustMeta(day.trust_level)} />
                    {day.flags.map((flag) => (
                        <StatusBadge key={flag} tone="warning">
                            {flagLabel(flag)}
                        </StatusBadge>
                    ))}
                    {canCorrect && (
                        <Button size="sm" variant="ghost" asChild>
                            <Link href={`/corrections?from=${day.work_date}&to=${day.work_date}`}>Ajukan koreksi</Link>
                        </Button>
                    )}
                </div>

                {day.reviewed_at && (
                    <InlineAlert tone={day.trust_level === 'review' ? 'warning' : 'success'} title={`Ditinjau ${formatDateTime(day.reviewed_at)}`}>
                        {day.review_note ?? 'Tidak ada catatan tambahan.'}
                    </InlineAlert>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Jam kerja"
                        value={formatMinutes(day.worked_minutes)}
                        icon={TimerReset}
                        hint={`Istirahat ${formatMinutes(day.break_minutes)}`}
                    />
                    <StatCard
                        label="Keterlambatan"
                        value={formatMinutes(day.late_minutes)}
                        icon={Clock3}
                        tone={day.late_minutes > 0 ? 'warning' : 'neutral'}
                        hint="Setelah toleransi shift"
                    />
                    <StatCard
                        label="Pulang cepat"
                        value={formatMinutes(day.early_leave_minutes)}
                        icon={MapPin}
                        tone={day.early_leave_minutes > 0 ? 'warning' : 'neutral'}
                        hint="Selisih jam pulang"
                    />
                    <StatCard
                        label="Lembur"
                        value={formatMinutes(day.overtime_minutes)}
                        icon={CalendarClock}
                        tone={day.overtime_minutes > 0 ? 'success' : 'neutral'}
                        hint="Berdasarkan pengajuan disetujui"
                    />
                </div>

                <div className="grid items-start gap-6 xl:grid-cols-[1.4fr_1fr]">
                    <SectionCard title="Rekam punch" description={`${day.punches.length} punch pada hari ini`}>
                        <TimeRail punches={day.punches} />
                        {day.punches.some((punch) => punch.risk_flags.length > 0) && (
                            <div className="mt-4 space-y-3 border-t pt-4">
                                {day.punches
                                    .filter((punch) => punch.risk_flags.length > 0)
                                    .map((punch) => (
                                        <div key={punch.id} className="flex flex-wrap items-center justify-between gap-2 text-[12px]">
                                            <span className="mono tabular">
                                                {punch.type === 'in' ? 'Masuk' : 'Pulang'} {formatTime(punch.punched_at)}
                                            </span>
                                            <RiskFlags flags={punch.risk_flags} />
                                        </div>
                                    ))}
                            </div>
                        )}
                    </SectionCard>

                    <div className="space-y-6">
                        <SectionCard title="Jadwal">
                            {schedule?.shift ? (
                                <div className="space-y-3">
                                    <div className="flex items-center gap-2">
                                        <span className="size-2.5 rounded-full" style={{ backgroundColor: schedule.shift.color }} aria-hidden />
                                        <p className="font-semibold">{schedule.shift.name}</p>
                                        <StatusBadge tone={schedule.status === 'published' ? 'success' : 'neutral'}>
                                            {schedule.status === 'published' ? 'Terbit' : 'Draf'}
                                        </StatusBadge>
                                    </div>
                                    <p className="mono tabular text-2xl font-semibold">
                                        {schedule.shift.start_time} – {schedule.shift.end_time}
                                    </p>
                                    <KeyValueList>
                                        <KeyValue label="Toleransi telat" value={`${schedule.shift.late_tolerance_minutes} menit`} mono />
                                        <KeyValue
                                            label="Toleransi pulang cepat"
                                            value={`${schedule.shift.early_leave_tolerance_minutes} menit`}
                                            mono
                                        />
                                        <KeyValue label="Istirahat" value={`${schedule.shift.break_minutes} menit`} mono />
                                        <KeyValue label="Lokasi jadwal" value={schedule.location?.name ?? location?.name ?? 'Belum ditetapkan'} />
                                    </KeyValueList>
                                </div>
                            ) : (
                                <p className="text-muted-foreground text-sm">Tidak ada jadwal pada hari ini.</p>
                            )}
                        </SectionCard>

                        <SectionCard title="Lokasi kerja">
                            {location ? (
                                <div className="space-y-3">
                                    <p className="font-medium">{location.name}</p>
                                    <KeyValueList>
                                        <KeyValue label="Radius" value={`${location.radius_m} m`} mono />
                                        <KeyValue label="Mode validasi" value={location.mode.replaceAll('_', ' ')} />
                                        <KeyValue
                                            label="Koordinat"
                                            value={
                                                location.latitude != null && location.longitude != null
                                                    ? `${location.latitude}, ${location.longitude}`
                                                    : 'Belum diisi'
                                            }
                                            mono
                                        />
                                    </KeyValueList>
                                    {location.latitude != null && location.longitude != null && (
                                        <a
                                            className="inline-flex min-h-9 items-center gap-1.5 text-[12px] font-medium underline"
                                            href={`https://www.openstreetmap.org/?mlat=${location.latitude}&mlon=${location.longitude}#map=17/${location.latitude}/${location.longitude}`}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <MapPin className="size-3.5" /> Lihat titik lokasi
                                        </a>
                                    )}
                                </div>
                            ) : (
                                <p className="text-muted-foreground text-sm">Karyawan belum ditempatkan pada lokasi kerja.</p>
                            )}
                        </SectionCard>
                    </div>
                </div>

                <div className="grid items-start gap-6 xl:grid-cols-2">
                    <SectionCard title="Penyesuaian absensi" description="Perubahan dari koreksi yang disetujui." bleed>
                        {day.adjustments.length === 0 ? (
                            <p className="text-muted-foreground p-5 text-sm">Belum ada penyesuaian.</p>
                        ) : (
                            <ul className="divide-y">
                                {day.adjustments.map((adjustment) => (
                                    <li key={adjustment.id} className="px-5 py-3">
                                        <p className="text-[13px] font-medium">
                                            {FIELD_LABELS[adjustment.field] ?? adjustment.field.replaceAll('_', ' ')}
                                        </p>
                                        <p className="mono tabular mt-1 text-[11px]">
                                            {adjustment.before_value ? formatDateTime(adjustment.before_value) : '—'}{' '}
                                            <span className="text-muted-foreground">→</span>{' '}
                                            {adjustment.after_value ? formatDateTime(adjustment.after_value) : '—'}
                                        </p>
                                        {adjustment.note && <p className="text-muted-foreground mt-1 text-[11px]">{adjustment.note}</p>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard title="Riwayat koreksi" description="Pengajuan koreksi untuk tanggal ini." bleed>
                        {day.corrections.length === 0 ? (
                            <p className="text-muted-foreground p-5 text-sm">Tidak ada pengajuan koreksi.</p>
                        ) : (
                            <ul className="divide-y">
                                {day.corrections.map((correction) => (
                                    <li key={correction.id} className="px-5 py-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="text-[13px] font-medium">{correction.type.replaceAll('_', ' ')}</p>
                                            <StatusBadge meta={requestMeta(correction.status)} />
                                        </div>
                                        <p className="text-muted-foreground mt-1 text-[12px]">{correction.reason}</p>
                                        <p className="text-muted-foreground mt-1 text-[11px]">
                                            {correction.requested_in_at ? `Masuk ${formatTime(correction.requested_in_at)}` : ''}
                                            {correction.requested_out_at ? ` · Pulang ${formatTime(correction.requested_out_at)}` : ''}
                                            {correction.approver ? ` · Ditinjau ${correction.approver.name}` : ''}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>

                <SectionCard title="Ringkasan teknis">
                    <KeyValueList>
                        <KeyValue label="Tanggal kerja" value={formatDate(day.work_date)} />
                        <KeyValue label="Masuk pertama" value={day.first_in_at ? formatDateTime(day.first_in_at) : 'Belum tercatat'} mono />
                        <KeyValue label="Pulang terakhir" value={day.last_out_at ? formatDateTime(day.last_out_at) : 'Belum tercatat'} mono />
                        <KeyValue label="Pengecualian" value={day.is_exception ? 'Ya' : 'Tidak'} />
                        <KeyValue label="Jumlah punch" value={String(day.punches.length)} mono />
                    </KeyValueList>
                </SectionCard>
            </PageShell>

            <ActionDialog
                open={reviewOpen}
                onOpenChange={setReviewOpen}
                title={reviewAction === 'verify' ? 'Verifikasi absensi' : 'Tandai untuk tinjauan'}
                description={
                    reviewAction === 'verify'
                        ? 'Verifikasi menandai punch sebagai tepercaya. Catatan bersifat opsional.'
                        : 'Tandai hari ini sebagai perlu tinjauan dengan catatan yang jelas.'
                }
                confirmLabel={reviewAction === 'verify' ? 'Verifikasi' : 'Tandai'}
                tone={reviewAction === 'verify' ? 'primary' : 'danger'}
                processing={processing}
                requireReason={reviewAction === 'flag'}
                reasonLabel="Catatan tinjauan"
                reasonPlaceholder="Contoh: punch masuk di luar radius, perlu konfirmasi atasan"
                reason={note}
                onReasonChange={setNote}
                minLength={reviewAction === 'flag' ? 10 : 0}
                onSubmit={submitReview}
            />
        </AppLayout>
    );
}
