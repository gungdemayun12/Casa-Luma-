import { CheckboxField, InlineAlert } from '@/components/hadir/filters';
import { PageShell } from '@/components/hadir/page-header';
import { PersonAvatar } from '@/components/hadir/person';
import { QrScanner } from '@/components/hadir/qr-scanner';
import { SectionCard } from '@/components/hadir/section-card';
import { SelfieCapture } from '@/components/hadir/selfie-capture';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useClock } from '@/hooks/use-clock';
import MobileLayout from '@/layouts/mobile-layout';
import { type AttendanceLocation, isRecentLocation, trackAttendanceLocation } from '@/lib/attendance-location';
import {
    attendanceMeta,
    companyTimezone,
    csrfHeaders,
    flagLabel,
    formatCountdown,
    formatDistance,
    formatMinutes,
    formatTime,
    formatWorkDate,
    greeting,
    haversineMeters,
    shiftProgress,
    trustMeta,
} from '@/lib/hadir';
import { enqueue, listQueued, queuedCount, removeQueued } from '@/lib/offline-queue';
import { clearStoredDevice, ensureDevice, isPunchFailure, NetworkError, newPunchId, sendPunch } from '@/lib/punch-client';
import { Head, Link, router } from '@inertiajs/react';
import {
    Ban,
    Camera,
    CheckCircle2,
    CloudOff,
    Crop,
    LocateFixed,
    MapPin,
    Navigation,
    QrCode,
    RefreshCcw,
    Send,
    ShieldCheck,
    Smartphone,
    TriangleAlert,
    Wifi,
    WifiOff,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface ShiftInfo {
    id: number;
    name: string;
    color: string | null;
    break_minutes: number;
    late_tolerance_minutes: number;
    start_time: string;
    end_time: string;
    start_at: string;
    end_at: string;
}

interface LocationInfo {
    id: number;
    name: string;
    radius_m: number;
    mode: string;
    requires_qr: boolean;
    requires_wifi: boolean;
    has_coordinates: boolean;
    latitude: number | null;
    longitude: number | null;
}

interface ScheduleInfo {
    id: number;
    status: string;
    shift: ShiftInfo | null;
    location: LocationInfo | null;
}

interface PunchInfo {
    id: number;
    type: string;
    punched_at: string;
    trust_level: string;
    risk_flags: string[];
}

interface DayInfo {
    id: number;
    status: string | null;
    status_label: string | null;
    first_in_at: string | null;
    last_out_at: string | null;
    late_minutes: number;
    worked_minutes: number;
    overtime_minutes: number;
    trust_level: string | null;
    flags: string[];
    punches: PunchInfo[];
}

interface RecentDay {
    id: number;
    work_date: string;
    status: string | null;
    status_label: string | null;
    first_in_at: string | null;
    last_out_at: string | null;
    late_minutes: number;
    worked_minutes: number;
    shift: string | null;
}

interface RejectedQueueItem {
    id: string;
    capturedAt: string;
    message: string;
    code: string | null;
}

export default function MobileHome({
    employee,
    serverTime,
    today,
    schedule,
    day,
    nextType,
    consentRequired,
    consentVersion,
    recent,
    summary,
    pending,
    limits,
}: {
    employee: { id: number; name: string; employee_code: string; department: string | null; position: string | null };
    today: string;
    serverTime: string;
    schedule: ScheduleInfo | null;
    day: DayInfo | null;
    nextType: 'in' | 'out' | null;
    consentRequired: boolean;
    consentVersion: string;
    recent: RecentDay[];
    summary: { present: number; late: number; absent: number; leave: number; overtime_minutes: number };
    pending: { leave: number; overtime: number; correction: number; shift_swap: number };
    devices: { id: number; name: string; platform: string | null; last_seen_at: string | null }[];
    limits: { max_offline_punches: number; offline_queue_ttl_hours: number; max_devices: number; low_accuracy_threshold_m: number };
}) {
    const { now, time, date } = useClock(1000);
    const [online, setOnline] = useState(true);
    const [open, setOpen] = useState(false);
    const [consentChecked, setConsentChecked] = useState(false);
    const [consentBusy, setConsentBusy] = useState(false);
    const [consentError, setConsentError] = useState<string | null>(null);
    const [selfie, setSelfie] = useState<Blob | null>(null);
    const [selfieKey, setSelfieKey] = useState(0);
    const [coords, setCoords] = useState<AttendanceLocation | null>(null);
    const [locating, setLocating] = useState(false);
    const [geoError, setGeoError] = useState<string | null>(null);
    const [qrToken, setQrToken] = useState('');
    const [showQr, setShowQr] = useState(false);
    const [sending, setSending] = useState(false);
    const [recoveringDevice, setRecoveringDevice] = useState(false);
    const [result, setResult] = useState<Awaited<ReturnType<typeof sendPunch>> | null>(null);
    const [punchError, setPunchError] = useState<{ message: string; code: string | null; flags: string[]; punchId: number | null } | null>(null);
    const [deviceError, setDeviceError] = useState<string | null>(null);
    const [queued, setQueued] = useState(0);
    const [syncing, setSyncing] = useState(false);
    const [queueNotice, setQueueNotice] = useState<string | null>(null);
    const [rejected, setRejected] = useState<RejectedQueueItem[]>([]);
    const flushing = useRef(false);
    const registering = useRef(false);
    const stopLocation = useRef<(() => void) | null>(null);

    const [serverClock, setServerClock] = useState(() => ({ server: Date.parse(serverTime), client: Date.now() }));
    useEffect(() => {
        setServerClock({ server: Date.parse(serverTime), client: Date.now() });
    }, [serverTime]);
    const adjustedNow = Number.isFinite(serverClock.server) ? now.getTime() + serverClock.server - serverClock.client : now.getTime();
    const shift = schedule?.shift ?? null;
    const checkInClosed = nextType === 'in' && shift !== null && adjustedNow >= Date.parse(shift.end_at);
    const location = schedule?.location ?? null;
    const accuracyThreshold = limits.low_accuracy_threshold_m;
    const maxQueue = limits.max_offline_punches;
    const ttlHours = limits.offline_queue_ttl_hours;

    useEffect(() => {
        setOnline(navigator.onLine);
        const goOnline = () => setOnline(true);
        const goOffline = () => setOnline(false);
        window.addEventListener('online', goOnline);
        window.addEventListener('offline', goOffline);
        return () => {
            window.removeEventListener('online', goOnline);
            window.removeEventListener('offline', goOffline);
        };
    }, []);

    const refreshQueue = useCallback(async () => {
        setQueued(await queuedCount(ttlHours));
    }, [ttlHours]);

    const flushQueue = useCallback(async () => {
        if (flushing.current || !navigator.onLine) return;
        const items = await listQueued(ttlHours);
        if (items.length === 0) {
            setQueued(0);
            return;
        }

        flushing.current = true;
        setSyncing(true);
        let delivered = 0;
        const failures: RejectedQueueItem[] = [];

        try {
            for (const item of items) {
                try {
                    const sentAt = new Date().toISOString();
                    await sendPunch(
                        {
                            type: item.type,
                            latitude: item.latitude,
                            longitude: item.longitude,
                            accuracyM: item.accuracyM,
                            selfie: item.selfie,
                            qrToken: item.qrToken,
                            deviceToken: item.deviceToken,
                        },
                        { idempotencyKey: item.id, punchedAt: sentAt, clientTime: sentAt },
                    );
                    await removeQueued(item.id);
                    delivered += 1;
                } catch (error) {
                    if (error instanceof NetworkError) {
                        break;
                    }
                    if (isPunchFailure(error)) {
                        await removeQueued(item.id);
                        failures.push({
                            id: item.id,
                            capturedAt: item.capturedAt,
                            message: error.punchFailure.message,
                            code: error.punchFailure.code,
                        });
                        if (error.punchFailure.code === 'device_not_registered') {
                            clearStoredDevice();
                        }
                        continue;
                    }
                    break;
                }
            }
        } finally {
            setQueued(await queuedCount(ttlHours));
            setSyncing(false);
            flushing.current = false;
        }

        if (failures.length > 0) {
            setRejected((current) => [...failures, ...current].slice(0, 5));
        }
        if (delivered > 0 || failures.length > 0) {
            setQueueNotice(delivered > 0 ? `${delivered} punch tertunda berhasil dikirim ke server.` : null);
            router.reload({ only: ['day', 'nextType', 'recent', 'summary', 'schedule'] });
        }
    }, [ttlHours]);

    useEffect(() => {
        void refreshQueue();
    }, [refreshQueue]);

    useEffect(() => {
        if (online) void flushQueue();
    }, [online, flushQueue]);

    useEffect(() => {
        const onVisible = () => {
            if (document.visibilityState === 'visible' && navigator.onLine) {
                void flushQueue();
            }
        };
        window.addEventListener('focus', onVisible);
        document.addEventListener('visibilitychange', onVisible);
        return () => {
            window.removeEventListener('focus', onVisible);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [flushQueue]);

    // Register this browser once per session so punches can be signed.
    useEffect(() => {
        if (consentRequired || registering.current || !navigator.onLine) return;
        registering.current = true;
        ensureDevice()
            .then(() => setDeviceError(null))
            .catch((error: unknown) => {
                if (error instanceof NetworkError) return;
                setDeviceError(error instanceof Error ? error.message : 'Perangkat tidak dapat didaftarkan.');
            });
    }, [consentRequired]);

    const acceptConsent = async () => {
        setConsentBusy(true);
        setConsentError(null);
        try {
            const response = await fetch('/m/api/consent', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...csrfHeaders(),
                },
                body: JSON.stringify({ accepted: true }),
                credentials: 'same-origin',
            });
            if (!response.ok) {
                const payload = (await response.json().catch(() => ({}))) as { message?: string };
                throw new Error(payload.message ?? `Persetujuan tidak dapat disimpan (HTTP ${response.status}).`);
            }
            router.reload({ only: ['consentRequired', 'consentVersion'] });
        } catch (error) {
            setConsentError(error instanceof Error ? error.message : 'Persetujuan tidak dapat disimpan.');
        } finally {
            setConsentBusy(false);
        }
    };

    const clearLocationTracking = useCallback(() => {
        stopLocation.current?.();
        stopLocation.current = null;
    }, []);

    const locate = useCallback(() => {
        clearLocationTracking();
        setGeoError(null);
        setCoords(null);
        setLocating(false);
        if (consentRequired || !nextType) return;
        if (!navigator.geolocation) {
            setGeoError('Lokasi tidak tersedia di peramban ini. Gunakan peramban lain.');
            return;
        }
        setLocating(true);
        let latestFix: AttendanceLocation | null = null;
        stopLocation.current = trackAttendanceLocation(
            navigator.geolocation,
            (fix) => {
                latestFix = fix;
                setCoords(fix);
            },
            (error) => {
                setLocating(false);
                if (error?.code === 1) {
                    setCoords(null);
                    setGeoError('Izin lokasi ditolak. Aktifkan izin lokasi, lalu ulangi.');
                } else if (!isRecentLocation(latestFix)) {
                    setCoords(null);
                    setGeoError('Lokasi belum ditemukan. Pastikan GPS aktif, lalu ulangi di area terbuka.');
                }
            },
            accuracyThreshold,
        );
    }, [accuracyThreshold, clearLocationTracking, consentRequired, nextType]);

    useEffect(() => {
        locate();
        return clearLocationTracking;
    }, [locate, clearLocationTracking]);

    useEffect(() => {
        if (coords && !isRecentLocation(coords)) {
            setCoords(null);
            setGeoError('Lokasi kedaluwarsa. Tekan Ulangi untuk mengambil titik terbaru.');
            if (open && !sending) locate();
        }
    }, [coords, now, open, sending, locate]);

    const openPunch = () => {
        if (consentRequired || checkInClosed) return;
        setSelfie(null);
        setSelfieKey((key) => key + 1);
        setGeoError(null);
        setQrToken('');
        setShowQr(false);
        setPunchError(null);
        setOpen(true);
        if (!locating && !isRecentLocation(coords)) locate();
    };

    const closePunch = (next: boolean) => {
        setOpen(next);
        if (!next) {
            clearLocationTracking();
            setLocating(false);
            setSelfie(null);
            setCoords(null);
            setQrToken('');
            setShowQr(false);
            setPunchError(null);
        }
    };

    const distance =
        coords && location?.latitude !== null && location?.longitude !== null && location?.latitude !== undefined && location?.longitude !== undefined
            ? haversineMeters(coords.latitude, coords.longitude, location.latitude, location.longitude)
            : null;

    const accuracyBad = coords?.accuracy !== null && coords?.accuracy !== undefined && coords.accuracy > accuracyThreshold;
    const outsideRadius = distance !== null && location !== null && distance > location.radius_m;
    const requiresQr = Boolean(location?.requires_qr);
    const canSubmit =
        Boolean(selfie) &&
        isRecentLocation(coords) &&
        nextType !== null &&
        !consentRequired &&
        !checkInClosed &&
        !outsideRadius &&
        (!requiresQr || qrToken.length > 0) &&
        !sending;

    const submit = useCallback(
        async (capturedSelfie: Blob | null = selfie) => {
            const type = nextType;
            if (
                !type ||
                !capturedSelfie ||
                !isRecentLocation(coords) ||
                sending ||
                consentRequired ||
                outsideRadius ||
                checkInClosed ||
                (requiresQr && !qrToken)
            )
                return;
            setSending(true);
            setPunchError(null);
            setQueueNotice(null);

            let deviceToken: string;
            try {
                const device = await ensureDevice();
                deviceToken = device.token;
            } catch (error) {
                setSending(false);
                setPunchError({
                    message:
                        error instanceof NetworkError
                            ? 'Koneksi terputus dan perangkat belum terdaftar. Sambungkan internet sekali untuk mendaftarkan perangkat, lalu coba lagi.'
                            : error instanceof Error
                              ? error.message
                              : 'Perangkat tidak dapat didaftarkan.',
                    code: 'device_not_registered',
                    flags: [],
                    punchId: null,
                });
                return;
            }

            if (!isRecentLocation(coords)) {
                setSending(false);
                locate();
                return;
            }
            clearLocationTracking();
            setLocating(false);
            let activeDeviceToken = deviceToken;
            let idempotencyKey = newPunchId();
            let capturedAt = new Date().toISOString();

            try {
                const createAttempt = (token: string) => ({
                    type,
                    latitude: coords.latitude,
                    longitude: coords.longitude,
                    accuracyM: coords.accuracy,
                    selfie: capturedSelfie,
                    qrToken: requiresQr ? qrToken : null,
                    deviceToken: token,
                });
                let payload: Awaited<ReturnType<typeof sendPunch>>;

                try {
                    payload = await sendPunch(createAttempt(activeDeviceToken), {
                        idempotencyKey,
                        punchedAt: capturedAt,
                        clientTime: capturedAt,
                    });
                } catch (error) {
                    if (!isPunchFailure(error) || error.punchFailure.code !== 'device_not_registered') {
                        throw error;
                    }

                    clearStoredDevice();
                    setRecoveringDevice(true);
                    let replacement: Awaited<ReturnType<typeof ensureDevice>>;
                    try {
                        replacement = await ensureDevice();
                    } catch (recoveryError) {
                        setPunchError({
                            message:
                                recoveryError instanceof NetworkError
                                    ? 'Koneksi terputus saat mendaftarkan ulang perangkat. Absensi belum terkirim. Sambungkan internet lalu coba lagi.'
                                    : recoveryError instanceof Error
                                      ? recoveryError.message
                                      : 'Perangkat tidak dapat didaftarkan ulang.',
                            code: 'device_not_registered',
                            flags: [],
                            punchId: null,
                        });
                        return;
                    } finally {
                        setRecoveringDevice(false);
                    }

                    if (!isRecentLocation(coords)) {
                        setPunchError({
                            message: 'Perangkat sudah diperbarui, tetapi lokasi sudah kedaluwarsa. Tunggu lokasi terbaru lalu kirim absensi lagi.',
                            code: 'location_stale',
                            flags: [],
                            punchId: null,
                        });
                        locate();
                        return;
                    }

                    activeDeviceToken = replacement.token;
                    idempotencyKey = newPunchId();
                    capturedAt = new Date().toISOString();
                    payload = await sendPunch(createAttempt(activeDeviceToken), {
                        idempotencyKey,
                        punchedAt: capturedAt,
                        clientTime: capturedAt,
                    });
                }

                setResult(payload);
                setOpen(false);
                setSelfie(null);
                setCoords(null);
                router.reload({ only: ['day', 'nextType', 'recent', 'summary', 'schedule', 'serverTime'] });
            } catch (error) {
                if (error instanceof NetworkError) {
                    const saved = await enqueue(
                        {
                            id: idempotencyKey,
                            type,
                            capturedAt,
                            latitude: coords.latitude,
                            longitude: coords.longitude,
                            accuracyM: coords.accuracy,
                            qrToken: requiresQr ? qrToken : null,
                            deviceToken: activeDeviceToken,
                            selfie: capturedSelfie,
                            queuedAt: Date.now(),
                        },
                        maxQueue,
                        ttlHours,
                    );
                    if (saved) {
                        setOpen(false);
                        setSelfie(null);
                        setCoords(null);
                        setQueueNotice(
                            `Punch ${type === 'in' ? 'masuk' : 'pulang'} disimpan di perangkat. Status menunggu koneksi; belum diterima server.`,
                        );
                        await refreshQueue();
                    } else {
                        setPunchError({
                            message: `Antrean offline penuh (maksimum ${maxQueue} punch). Sambungkan internet untuk mengirim punch tertunda sebelum mencoba lagi.`,
                            code: 'offline_queue_full',
                            flags: [],
                            punchId: null,
                        });
                    }
                } else if (isPunchFailure(error)) {
                    if (error.punchFailure.code === 'device_not_registered') {
                        clearStoredDevice();
                    }
                    if (error.punchFailure.code === 'consent_required') {
                        router.reload({ only: ['consentRequired', 'consentVersion'] });
                    }
                    setPunchError({
                        message: error.punchFailure.message,
                        code: error.punchFailure.code,
                        flags: [],
                        punchId: null,
                    });
                } else {
                    setPunchError({
                        message: error instanceof Error ? error.message : 'Punch gagal dikirim.',
                        code: null,
                        flags: [],
                        punchId: null,
                    });
                }
            } finally {
                setSending(false);
            }
        },
        [
            coords,
            maxQueue,
            nextType,
            qrToken,
            refreshQueue,
            requiresQr,
            sending,
            selfie,
            ttlHours,
            consentRequired,
            outsideRadius,
            checkInClosed,
            locate,
            clearLocationTracking,
        ],
    );

    const handleSelfieCapture = (capturedSelfie: Blob | null) => {
        setSelfie(capturedSelfie);
    };

    const shiftState = (() => {
        if (!shift) return null;
        const start = new Date(shift.start_at);
        const end = new Date(shift.end_at);
        if (now < start) return { label: 'Mulai dalam', value: formatCountdown(shift.start_at, now), progress: 0 };
        if (now > end) return { label: 'Shift selesai', value: formatCountdown(shift.end_at, now), progress: 100 };
        return { label: 'Selesai dalam', value: formatCountdown(shift.end_at, now), progress: shiftProgress(shift.start_at, shift.end_at, now) };
    })();

    const dayMeta = attendanceMeta(day?.status);
    const pendingTotal = pending.leave + pending.overtime + pending.correction + pending.shift_swap;

    return (
        <MobileLayout title="Beranda">
            <Head title="Beranda" />
            <PageShell className="gap-4 px-0 pt-0 pb-0">
                <section className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <p className="text-muted-foreground text-[11px] font-medium tracking-[0.18em] uppercase">{greeting()}</p>
                        <h1 className="mt-0.5 truncate text-[22px] leading-tight font-semibold tracking-tight">{employee.name}</h1>
                        <p className="text-muted-foreground mono mt-0.5 text-[11px]">
                            {employee.employee_code}
                            {employee.department ? ` · ${employee.department}` : ''}
                            {employee.position ? ` · ${employee.position}` : ''}
                        </p>
                    </div>
                    <PersonAvatar name={employee.name} size="lg" />
                </section>

                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge tone={online ? 'success' : 'warning'} dot={false}>
                        {online ? <Wifi className="size-3" aria-hidden /> : <WifiOff className="size-3" aria-hidden />}
                        {online ? 'Online' : 'Offline'}
                    </StatusBadge>
                    <StatusBadge tone={day ? dayMeta.tone : 'neutral'}>{day ? dayMeta.label : 'Belum absen'}</StatusBadge>
                    <span className="text-muted-foreground mono tabular text-[10px]">
                        {time} · {date} · {companyTimezone()}
                    </span>
                </div>

                {!online && (
                    <InlineAlert tone="warning" title="Sedang offline">
                        Punch tetap dapat disiapkan dan akan disimpan di perangkat. Punch tidak dianggap berhasil sampai server mengonfirmasi.
                    </InlineAlert>
                )}

                {consentRequired && (
                    <SectionCard title="Persetujuan privasi absensi" description={`Versi ${consentVersion}`}>
                        <div className="space-y-3">
                            <p className="text-muted-foreground text-[12px] leading-relaxed">
                                Sebelum absen pertama, Casa Luma memerlukan persetujuan Anda untuk memproses data berikut:
                            </p>
                            <ul className="space-y-2 text-[12px] leading-relaxed">
                                <li className="flex gap-2">
                                    <MapPin className="text-primary mt-0.5 size-4 shrink-0" aria-hidden />
                                    <span>Koordinat lokasi dan akurasi GPS saat Anda menekan tombol absen.</span>
                                </li>
                                <li className="flex gap-2">
                                    <Camera className="text-primary mt-0.5 size-4 shrink-0" aria-hidden />
                                    <span>Foto selfie untuk membuktikan kehadiran. Foto disimpan maksimal 90 hari di penyimpanan privat.</span>
                                </li>
                                <li className="flex gap-2">
                                    <Smartphone className="text-primary mt-0.5 size-4 shrink-0" aria-hidden />
                                    <span>Penanda perangkat agar punch tidak dapat dikirim dari perangkat tak dikenal.</span>
                                </li>
                                <li className="flex gap-2">
                                    <ShieldCheck className="text-primary mt-0.5 size-4 shrink-0" aria-hidden />
                                    <span>Data hanya dipakai untuk absensi dan payroll. Anda dapat meminta informasi atau koreksi melalui HR.</span>
                                </li>
                            </ul>
                            <CheckboxField
                                id="consent-check"
                                checked={consentChecked}
                                onChange={setConsentChecked}
                                label="Saya menyetujui pemrosesan data di atas"
                                description="Persetujuan disimpan bersama waktu, versi teks, dan alamat IP sesuai kebijakan privasi."
                            />
                            {consentError && (
                                <InlineAlert tone="danger" title="Persetujuan gagal disimpan">
                                    {consentError}
                                </InlineAlert>
                            )}
                            <Button className="min-h-11 w-full" disabled={!consentChecked || consentBusy} onClick={() => void acceptConsent()}>
                                <ShieldCheck /> {consentBusy ? 'Menyimpan...' : 'Setujui dan mulai absen'}
                            </Button>
                        </div>
                    </SectionCard>
                )}

                <section className="surface p-4 sm:p-5">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-muted-foreground text-[10px] font-semibold tracking-wide uppercase">Absensi hari ini</p>
                            {shift ? (
                                <>
                                    <h2 className="mt-1 text-[15px] font-semibold">{shift.name}</h2>
                                    <p className="text-muted-foreground mono tabular mt-1 text-[12px]">
                                        {shift.start_time} – {shift.end_time}
                                    </p>
                                </>
                            ) : (
                                <>
                                    <h2 className="mt-1 text-[15px] font-semibold">Tidak ada shift terjadwal</h2>
                                    <p className="text-muted-foreground mt-0.5 text-[12px]">
                                        Punch tetap dapat dicoba dan akan masuk tinjauan bila di luar jadwal.
                                    </p>
                                </>
                            )}
                        </div>
                        <StatusBadge tone={day ? dayMeta.tone : 'neutral'}>{day ? dayMeta.label : (shiftState?.label ?? 'Belum absen')}</StatusBadge>
                    </div>

                    {shiftState && (
                        <div className="mt-3">
                            <div className="text-muted-foreground mb-1 flex justify-between text-[10px]">
                                <span>{shiftState.label}</span>
                                <span className="mono tabular">{shiftState.value}</span>
                            </div>
                            <div className="bg-muted h-1.5 overflow-hidden rounded-full">
                                <div className="bg-primary h-full rounded-full" style={{ width: `${shiftState.progress}%` }} />
                            </div>
                        </div>
                    )}

                    <div className="bg-muted/30 mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 rounded-lg border px-3 py-2 text-[11px]">
                        <MapPin className="text-muted-foreground size-3.5 shrink-0" aria-hidden />
                        <span className="font-medium">{location?.name ?? 'Lokasi absensi belum ditentukan'}</span>
                        {location && <span className="text-muted-foreground">Radius {formatDistance(location.radius_m)}</span>}
                        {location?.requires_qr && (
                            <StatusBadge tone="warning" dot={false}>
                                <QrCode className="size-3" aria-hidden /> QR wajib
                            </StatusBadge>
                        )}
                        {location?.requires_wifi && (
                            <StatusBadge tone="warning" dot={false}>
                                <Wifi className="size-3" aria-hidden /> WiFi kantor
                            </StatusBadge>
                        )}
                    </div>

                    <div className="mt-3 grid grid-cols-2 gap-2">
                        <div className={`rounded-lg border p-3 ${nextType === 'in' ? 'border-primary/40 bg-primary/5' : 'bg-muted/20'}`}>
                            <p className="text-muted-foreground text-[10px] font-medium">Masuk</p>
                            <p className="mono tabular mt-1 text-[13px] font-semibold">
                                {day?.first_in_at ? formatTime(day.first_in_at) : 'Belum tercatat'}
                            </p>
                        </div>
                        <div className={`rounded-lg border p-3 ${nextType === 'out' ? 'border-primary/40 bg-primary/5' : 'bg-muted/20'}`}>
                            <p className="text-muted-foreground text-[10px] font-medium">Pulang</p>
                            <p className="mono tabular mt-1 text-[13px] font-semibold">
                                {day?.last_out_at ? formatTime(day.last_out_at) : 'Belum tercatat'}
                            </p>
                        </div>
                    </div>

                    <Button
                        type="button"
                        onClick={openPunch}
                        disabled={consentRequired || nextType === null || checkInClosed}
                        className="mt-3 min-h-12 w-full cursor-pointer justify-start gap-3 rounded-lg px-3 text-left disabled:cursor-not-allowed"
                        aria-label={nextType === 'in' ? 'Absen masuk' : nextType === 'out' ? 'Absen pulang' : 'Absensi hari ini sudah lengkap'}
                    >
                        <span className="bg-primary-foreground/10 flex size-9 shrink-0 items-center justify-center rounded-md">
                            {nextType === 'in' ? <Camera aria-hidden /> : nextType === 'out' ? <Send aria-hidden /> : <CheckCircle2 aria-hidden />}
                        </span>
                        <span className="flex min-w-0 flex-col items-start">
                            <span className="text-[13px] font-semibold">
                                {nextType === 'in' ? 'Absen masuk' : nextType === 'out' ? 'Absen pulang' : 'Absensi selesai'}
                            </span>
                            <span className="text-[10px] font-normal opacity-80">
                                {consentRequired
                                    ? 'Setujui privasi untuk mulai absen'
                                    : nextType === null
                                      ? 'Masuk dan pulang sudah tercatat hari ini'
                                      : 'Ambil selfie untuk mengirim'}
                            </span>
                        </span>
                    </Button>

                    {day?.late_minutes ? <p className="text-warning mt-2 text-[11px]">Terlambat {formatMinutes(day.late_minutes)}</p> : null}
                </section>

                {deviceError && (
                    <InlineAlert tone="danger" title="Perangkat belum terdaftar">
                        {deviceError}{' '}
                        <Link href="/m/profile" className="font-semibold underline">
                            Kelola perangkat
                        </Link>
                    </InlineAlert>
                )}

                {(queued > 0 || rejected.length > 0 || syncing) && (
                    <SectionCard title="Antrean offline" description="Punch tersimpan lokal, bukan status berhasil.">
                        <div className="space-y-3">
                            {syncing && (
                                <p className="text-info inline-flex items-center gap-1.5 text-[12px] font-medium">
                                    <RefreshCcw className="size-3.5 animate-spin" aria-hidden /> Mengirim punch tertunda...
                                </p>
                            )}
                            {queued > 0 && (
                                <div className="bg-muted/40 flex items-start gap-2 rounded-xl border p-3">
                                    <CloudOff className="text-warning mt-0.5 size-4 shrink-0" aria-hidden />
                                    <div className="min-w-0 flex-1">
                                        <p className="text-[12px] font-semibold">{queued} punch menunggu koneksi</p>
                                        <p className="text-muted-foreground text-[11px]">
                                            Akan dikirim otomatis saat online. Batas antrean {maxQueue} punch atau {ttlHours} jam.
                                        </p>
                                    </div>
                                    <Button size="sm" variant="outline" onClick={() => void flushQueue()} disabled={!online || syncing}>
                                        Kirim
                                    </Button>
                                </div>
                            )}
                            {rejected.map((item) => (
                                <div key={item.id} className="border-danger/25 bg-danger-soft rounded-xl border p-3">
                                    <p className="text-danger flex items-center gap-1.5 text-[12px] font-semibold">
                                        <Ban className="size-3.5" aria-hidden /> Punch ditolak server
                                    </p>
                                    <p className="text-muted-foreground mt-1 text-[11px] leading-relaxed">
                                        {formatTime(item.capturedAt)} · {item.message}
                                        {item.code ? ` (${item.code})` : ''}
                                    </p>
                                    <Link href="/corrections" className="text-danger mt-1 inline-block text-[11px] font-semibold underline">
                                        Ajukan koreksi
                                    </Link>
                                </div>
                            ))}
                        </div>
                    </SectionCard>
                )}

                {queueNotice && (
                    <InlineAlert tone="info" title="Punch tertunda">
                        {queueNotice}
                    </InlineAlert>
                )}

                <section className="grid grid-cols-2 gap-2">
                    <SummaryTile label="Hadir bulan ini" value={summary.present} tone="success" />
                    <SummaryTile label="Telat" value={summary.late} tone={summary.late > 0 ? 'warning' : 'neutral'} />
                    <SummaryTile label="Cuti" value={summary.leave} tone="info" />
                    <SummaryTile label="Lembur" value={formatMinutes(summary.overtime_minutes)} tone="primary" />
                </section>

                {pendingTotal > 0 && (
                    <Link href="/m/requests" className="surface hover:bg-accent/40 flex items-center justify-between gap-3 p-4 transition-colors">
                        <div className="flex items-center gap-3">
                            <span className="bg-warning-soft text-warning border-warning/25 flex size-9 items-center justify-center rounded-full border">
                                <TriangleAlert className="size-4" aria-hidden />
                            </span>
                            <div>
                                <p className="text-[13px] font-semibold">{pendingTotal} pengajuan menunggu</p>
                                <p className="text-muted-foreground text-[11px]">
                                    {pending.leave} cuti · {pending.overtime} lembur · {pending.correction} koreksi · {pending.shift_swap} tukar shift
                                </p>
                            </div>
                        </div>
                        <span className="text-muted-foreground text-[11px]">Lihat</span>
                    </Link>
                )}

                <SectionCard
                    title="Aktivitas terakhir"
                    description="Tujuh hari kerja terakhir."
                    bleed
                    actions={
                        <Link href="/m/history" className="text-primary text-[11px] font-semibold underline-offset-4 hover:underline">
                            Semua riwayat
                        </Link>
                    }
                >
                    {recent.length === 0 ? (
                        <p className="text-muted-foreground px-5 py-8 text-center text-[12px]">Belum ada data kehadiran.</p>
                    ) : (
                        <ul className="divide-y">
                            {recent.slice(0, 5).map((item) => {
                                const meta = attendanceMeta(item.status);
                                return (
                                    <li key={item.id} className="flex items-center justify-between gap-3 px-5 py-2.5">
                                        <div className="min-w-0">
                                            <p className="text-[12px] font-medium">
                                                {formatWorkDate(item.work_date, { weekday: 'short', day: 'numeric', month: 'short' })}
                                            </p>
                                            <p className="text-muted-foreground mono tabular text-[10px]">
                                                {formatTime(item.first_in_at)} – {formatTime(item.last_out_at)}
                                                {item.shift ? ` · ${item.shift}` : ''}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            {item.late_minutes > 0 && (
                                                <span className="text-warning mono text-[10px]">+{formatMinutes(item.late_minutes)}</span>
                                            )}
                                            <StatusBadge meta={meta} />
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </SectionCard>

                <p className="text-muted-foreground flex items-start gap-1.5 px-1 text-[10px] leading-relaxed">
                    <LocateFixed className="mt-0.5 size-3 shrink-0" aria-hidden />
                    Casa Luma memakai GPS, selfie, perangkat terdaftar, dan (bila diaktifkan) QR lokasi. PWA tidak dapat mendeteksi mock location
                    secara native; punch berisiko tetap masuk tinjauan HR.
                </p>
            </PageShell>

            <Dialog open={open} onOpenChange={closePunch}>
                <DialogContent className="flex max-h-[92dvh] w-[calc(100vw-1rem)] max-w-md flex-col gap-0 overflow-hidden p-0">
                    <DialogHeader className="shrink-0 border-b px-4 py-4 pr-12 text-left">
                        <DialogTitle>{nextType === 'in' ? 'Absen masuk' : 'Absen pulang'}</DialogTitle>
                        <DialogDescription>
                            Ambil selfie dan periksa pratinjau sebelum mengirim. GPS disiapkan sambil Anda mengambil foto.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                        <div className="bg-muted/30 rounded-xl border p-3">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="text-[11px] font-semibold tracking-wide uppercase">Lokasi</p>
                                    {locating && !coords ? (
                                        <p className="text-muted-foreground mt-1 inline-flex items-center gap-1.5 text-[12px]">
                                            <Navigation className="size-3.5 animate-pulse" aria-hidden />
                                            Mengambil lokasi... Anda bisa lanjut selfie.
                                        </p>
                                    ) : coords ? (
                                        <div className="mt-1 space-y-1">
                                            <p className="mono tabular text-[12px]">
                                                {coords.latitude.toFixed(6)}, {coords.longitude.toFixed(6)}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-2 text-[11px]">
                                                <span className={`inline-flex items-center gap-1 ${accuracyBad ? 'text-warning' : 'text-success'}`}>
                                                    <Crop className="size-3" aria-hidden /> Perkiraan GPS ±{Math.round(coords.accuracy)} m
                                                </span>
                                                {distance !== null && (
                                                    <span
                                                        className={`inline-flex items-center gap-1 ${outsideRadius ? 'text-danger' : 'text-success'}`}
                                                    >
                                                        <MapPin className="size-3" aria-hidden /> {formatDistance(distance)} dari lokasi
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    ) : (
                                        <p className="text-muted-foreground mt-1 text-[12px]">{geoError ?? 'Lokasi belum diambil.'}</p>
                                    )}
                                </div>
                                <Button size="sm" variant="outline" onClick={locate} disabled={locating}>
                                    <RefreshCcw /> Ulangi
                                </Button>
                            </div>

                            {locating && coords && (
                                <p role="status" className="text-muted-foreground mt-2 text-[11px]">
                                    GPS sedang diperbarui. Tidak perlu menunggu jika tombol kirim sudah aktif.
                                </p>
                            )}
                            {accuracyBad && (
                                <div className="text-warning mt-2 text-[11px] leading-relaxed">
                                    GPS kurang akurat. Titik ini hanya perkiraan; absen akan ditandai untuk tinjauan HR.
                                </div>
                            )}
                            {outsideRadius && location && (
                                <p className="text-danger mt-2 text-[11px] leading-relaxed">
                                    Titik GPS di luar radius {formatDistance(location.radius_m)}. Dekati lokasi kerja, lalu ulangi GPS.
                                </p>
                            )}
                            {location?.requires_wifi && (
                                <p className="text-muted-foreground mt-2 text-[11px]">
                                    Jaringan WiFi kantor akan diperiksa server bila dikonfigurasi.
                                </p>
                            )}
                        </div>

                        {requiresQr && (
                            <div className="space-y-2">
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-[11px] font-semibold tracking-wide uppercase">QR lokasi</p>
                                    {qrToken ? <StatusBadge tone="success">QR siap</StatusBadge> : <StatusBadge tone="warning">Wajib</StatusBadge>}
                                </div>
                                <p className="text-muted-foreground text-[11px] leading-relaxed">
                                    QR berganti setiap 30 detik. Pindai tepat sebelum mengirim agar token belum kedaluwarsa.
                                </p>
                                {qrToken ? (
                                    <div className="bg-muted/30 flex items-center justify-between gap-2 rounded-xl border p-3">
                                        <p className="mono truncate text-[11px]">{qrToken}</p>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                setQrToken('');
                                                setShowQr(true);
                                            }}
                                        >
                                            Pindai ulang
                                        </Button>
                                    </div>
                                ) : showQr ? (
                                    <QrScanner onResult={setQrToken} disabled={sending} />
                                ) : (
                                    <Button variant="outline" className="min-h-11 w-full" onClick={() => setShowQr(true)}>
                                        <QrCode /> Buka pemindai QR
                                    </Button>
                                )}
                            </div>
                        )}

                        <div>
                            <p className="text-muted-foreground mb-1.5 text-[11px] font-semibold tracking-wide uppercase">Selfie</p>
                            {requiresQr && !qrToken ? (
                                <p className="bg-muted/30 text-muted-foreground rounded-lg border p-3 text-[12px] leading-relaxed">
                                    Pindai QR lokasi terlebih dahulu. Kamera selfie akan dibuka setelah QR siap.
                                </p>
                            ) : (
                                <SelfieCapture key={selfieKey} onCapture={handleSelfieCapture} disabled={sending} />
                            )}
                        </div>
                        {selfie && !sending && (
                            <p role="status" className="text-muted-foreground text-[12px]">
                                Periksa pratinjau. Ambil ulang jika perlu, lalu tekan Kirim absen.
                            </p>
                        )}
                        {sending && selfie && (
                            <p role="status" className="text-info text-[12px]">
                                {recoveringDevice ? 'Perangkat diperbarui, absensi akan dikirim ulang.' : 'Selfie siap, absensi sedang dikirim.'}
                            </p>
                        )}

                        {punchError && (
                            <InlineAlert tone="danger" title="Punch tidak dapat dikirim">
                                <p>{punchError.message}</p>
                                {punchError.punchId && (
                                    <Link href="/corrections" className="mt-1 inline-block font-semibold underline">
                                        Ajukan koreksi untuk punch ini
                                    </Link>
                                )}
                            </InlineAlert>
                        )}

                        {!online && !punchError && (
                            <InlineAlert tone="warning" title="Tidak ada koneksi">
                                Punch akan disimpan di perangkat dan dikirim otomatis saat online. Tombol ini tidak menandai punch sebagai berhasil.
                            </InlineAlert>
                        )}
                    </div>

                    {checkInClosed && (
                        <p role="status" className="text-danger px-4 pb-3 text-sm">
                            Waktu absen masuk sudah berakhir. Hubungi HR untuk koreksi kehadiran.
                        </p>
                    )}
                    <DialogFooter className="shrink-0 flex-row items-center gap-2 border-t p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">
                        <Button type="button" variant="outline" className="min-h-11" onClick={() => closePunch(false)} disabled={sending}>
                            Batal
                        </Button>
                        <Button type="button" onClick={() => void submit()} disabled={!canSubmit} className="min-h-11 flex-1">
                            {sending ? <RefreshCcw className="animate-spin" /> : online ? <Send /> : <CloudOff />}
                            {recoveringDevice ? 'Memperbarui perangkat...' : sending ? 'Mengirim...' : online ? 'Kirim absen' : 'Simpan offline'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={result !== null}
                onOpenChange={(next) => {
                    if (!next) setResult(null);
                }}
            >
                <DialogContent className="max-w-[calc(100vw-1.5rem)] p-5">
                    <DialogHeader>
                        <div className="border-success/30 bg-success-soft text-success mx-auto flex size-12 items-center justify-center rounded-full border">
                            <CheckCircle2 className="size-6" aria-hidden />
                        </div>
                        <DialogTitle className="text-center">Punch tercatat di server</DialogTitle>
                        <DialogDescription className="text-center">{result?.message}</DialogDescription>
                    </DialogHeader>
                    {result && (
                        <div className="space-y-3">
                            <div className="bg-muted/30 rounded-xl border p-3">
                                <p className="mono tabular text-center text-[22px] font-semibold">{formatTime(result.punch.punched_at)}</p>
                                <p className="text-muted-foreground mt-1 text-center text-[11px]">
                                    {result.punch.type === 'in' ? 'Masuk' : 'Pulang'} ·{' '}
                                    {formatWorkDate(today, { weekday: 'long', day: 'numeric', month: 'long' })}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center justify-center gap-2">
                                <StatusBadge meta={trustMeta(result.punch.trust_level)} />
                                {result.punch.distance_m !== null && (
                                    <StatusBadge tone="info" dot={false}>
                                        <MapPin className="size-3" aria-hidden /> {formatDistance(result.punch.distance_m)}
                                    </StatusBadge>
                                )}
                            </div>
                            {result.punch.risk_flags.length > 0 && (
                                <InlineAlert tone="warning" title="Punch masuk tinjauan">
                                    <ul className="list-inside list-disc">
                                        {result.punch.risk_flags.map((flag) => (
                                            <li key={flag}>{flagLabel(flag)}</li>
                                        ))}
                                    </ul>
                                </InlineAlert>
                            )}
                            {result.day && (
                                <p className="text-muted-foreground text-center text-[11px]">
                                    Status hari ini: {attendanceMeta(result.day.status).label}
                                    {result.day.late_minutes > 0 ? ` · telat ${formatMinutes(result.day.late_minutes)}` : ''}
                                </p>
                            )}
                        </div>
                    )}
                    <DialogFooter>
                        <Button className="w-full" onClick={() => setResult(null)}>
                            Selesai
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </MobileLayout>
    );
}

function SummaryTile({
    label,
    value,
    tone,
}: {
    label: string;
    value: number | string;
    tone: 'success' | 'warning' | 'info' | 'primary' | 'neutral';
}) {
    const color = {
        success: 'text-success',
        warning: 'text-warning',
        info: 'text-info',
        primary: 'text-primary',
        neutral: 'text-foreground',
    }[tone];

    return (
        <div className="surface p-3.5">
            <p className="text-muted-foreground text-[10px] font-medium tracking-wide">{label}</p>
            <p className={`mono tabular mt-1 text-[20px] leading-none font-semibold ${color}`}>{value}</p>
        </div>
    );
}
