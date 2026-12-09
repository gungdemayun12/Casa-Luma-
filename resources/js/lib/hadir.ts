import { cn } from '@/lib/utils';

export const DEFAULT_TIMEZONE = 'Asia/Makassar';

export type Tone = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'primary';

export function companyTimezone(): string {
    if (typeof document !== 'undefined') {
        return document.documentElement.dataset.timezone || DEFAULT_TIMEZONE;
    }

    return DEFAULT_TIMEZONE;
}

export function toneClass(tone: Tone | string | null | undefined): string {
    switch (tone) {
        case 'success':
            return 'border-success/25 bg-success-soft text-success';
        case 'warning':
            return 'border-warning/30 bg-warning-soft text-warning';
        case 'danger':
            return 'border-danger/25 bg-danger-soft text-danger';
        case 'info':
            return 'border-info/25 bg-info-soft text-info';
        case 'primary':
            return 'border-primary/20 bg-accent text-primary';
        default:
            return 'border-border bg-muted text-muted-foreground';
    }
}

export function dateOnly(value: string | null | undefined): Date | null {
    if (!value) return null;
    const parts = value.slice(0, 10).split('-').map(Number);
    if (parts.length !== 3 || parts.some((part) => Number.isNaN(part))) return null;
    return new Date(Date.UTC(parts[0], parts[1] - 1, parts[2], 12, 0, 0));
}

function toDate(value: string | Date | null | undefined): Date | null {
    if (!value) return null;
    const date = value instanceof Date ? value : new Date(value);
    return Number.isNaN(date.getTime()) ? null : date;
}

export function formatWorkDate(
    value: string | null | undefined,
    options: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short', year: 'numeric' },
    locale = 'id-ID',
): string {
    const date = dateOnly(value);
    if (!date) return '—';
    return new Intl.DateTimeFormat(locale, { timeZone: 'UTC', ...options }).format(date);
}

export function formatDate(
    value: string | Date | null | undefined,
    options: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short', year: 'numeric' },
    locale = 'id-ID',
): string {
    const date = toDate(value);
    if (!date) return '—';
    return new Intl.DateTimeFormat(locale, { timeZone: companyTimezone(), ...options }).format(date);
}

export function formatDateTime(value: string | Date | null | undefined): string {
    return formatDate(value, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatTime(value: string | Date | null | undefined): string {
    const date = toDate(value);
    if (!date) return '—';
    return new Intl.DateTimeFormat('id-ID', {
        timeZone: companyTimezone(),
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    })
        .format(date)
        .replace('.', ':');
}

export function formatDayName(value: string | Date | null | undefined, short = true): string {
    return formatDate(value, { weekday: short ? 'short' : 'long' });
}

export function formatMonth(value: string | null | undefined): string {
    if (!value) return '—';
    const [year, month] = value.split('-').map(Number);
    if (!year || !month) return value;
    return new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, 1, 12)));
}

export function formatMonthShort(value: string | null | undefined): string {
    if (!value) return '—';
    const [year, month] = value.split('-').map(Number);
    if (!year || !month) return value;
    return new Intl.DateTimeFormat('id-ID', { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, 1, 12)));
}

export function formatMinutes(minutes: number | null | undefined): string {
    const total = Math.max(0, Math.round(Number(minutes ?? 0)));
    if (total < 60) return `${total}m`;
    const hours = Math.floor(total / 60);
    const rest = total % 60;
    return rest === 0 ? `${hours}j` : `${hours}j ${rest}m`;
}

export function formatHours(minutes: number | null | undefined, digits = 1): string {
    return `${(Number(minutes ?? 0) / 60).toLocaleString('id-ID', { maximumFractionDigits: digits, minimumFractionDigits: 0 })} j`;
}

export function formatRupiah(amount: number | string | null | undefined, options: { compact?: boolean; decimals?: boolean } = {}): string {
    const value = Number(amount ?? 0);
    if (options.compact && Math.abs(value) >= 1_000_000) {
        return `Rp ${(value / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
    }
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: options.decimals ? 2 : 0,
        maximumFractionDigits: options.decimals ? 2 : 0,
    }).format(value);
}

export function initials(name: string | null | undefined): string {
    if (!name) return '?';
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

export function roleLabel(role: string | null | undefined): string {
    return (
        {
            super_admin: 'Super Admin',
            hr_admin: 'HR Admin',
            manager: 'Manajer',
            employee: 'Karyawan',
            auditor: 'Auditor',
        }[role ?? ''] ?? 'Anggota'
    );
}

export interface StatusMeta {
    label: string;
    tone: Tone;
}

export function attendanceMeta(status: string | null | undefined): StatusMeta {
    return (
        (
            {
                present: { label: 'Hadir', tone: 'success' },
                late: { label: 'Telat', tone: 'warning' },
                absent: { label: 'Absen', tone: 'danger' },
                on_leave: { label: 'Cuti', tone: 'info' },
                holiday: { label: 'Libur', tone: 'neutral' },
                day_off: { label: 'Hari istirahat', tone: 'neutral' },
                off_schedule: { label: 'Tidak terjadwal', tone: 'neutral' },
            } as Record<string, StatusMeta>
        )[status ?? ''] ?? { label: 'Belum ada data', tone: 'neutral' }
    );
}

export function trustMeta(level: string | null | undefined): StatusMeta {
    return (
        (
            {
                verified: { label: 'Terverifikasi', tone: 'success' },
                review: { label: 'Perlu tinjauan', tone: 'warning' },
                blocked: { label: 'Diblokir', tone: 'danger' },
            } as Record<string, StatusMeta>
        )[level ?? ''] ?? { label: 'Belum dinilai', tone: 'neutral' }
    );
}

export function requestMeta(status: string | null | undefined): StatusMeta {
    return (
        (
            {
                pending: { label: 'Menunggu', tone: 'warning' },
                approved: { label: 'Disetujui', tone: 'success' },
                rejected: { label: 'Ditolak', tone: 'danger' },
                cancelled: { label: 'Dibatalkan', tone: 'neutral' },
            } as Record<string, StatusMeta>
        )[status ?? ''] ?? { label: status ?? '—', tone: 'neutral' }
    );
}

export function swapMeta(status: string | null | undefined): StatusMeta {
    return (
        (
            {
                pending_partner: { label: 'Menunggu rekan', tone: 'warning' },
                pending_approval: { label: 'Menunggu atasan', tone: 'warning' },
                pending_manager: { label: 'Menunggu atasan', tone: 'warning' },
                approved: { label: 'Disetujui', tone: 'success' },
                rejected: { label: 'Ditolak', tone: 'danger' },
                cancelled: { label: 'Dibatalkan', tone: 'neutral' },
            } as Record<string, StatusMeta>
        )[status ?? ''] ?? { label: status ?? '—', tone: 'neutral' }
    );
}

export function payrollMeta(status: string | null | undefined): StatusMeta {
    return (
        (
            {
                draft: { label: 'Draf', tone: 'neutral' },
                pending: { label: 'Menunggu persetujuan', tone: 'warning' },
                approved: { label: 'Disetujui', tone: 'success' },
                cancelled: { label: 'Dibatalkan', tone: 'danger' },
            } as Record<string, StatusMeta>
        )[status ?? ''] ?? { label: status ?? '—', tone: 'neutral' }
    );
}

export function dayTypeLabel(type: string | null | undefined): string {
    return (
        {
            workday: 'Hari kerja',
            holiday: 'Hari libur',
            day_off: 'Hari istirahat',
        }[type ?? ''] ?? 'Hari kerja'
    );
}

export function flagLabel(flag: string): string {
    return (
        {
            outside_geofence: 'Di luar geofence',
            unregistered_device: 'Perangkat tidak terdaftar',
            mock_location: 'Lokasi palsu',
            signature_invalid: 'Tanda tangan tidak valid',
            clock_skew: 'Jam perangkat menyimpang',
            qr_required: 'QR wajib',
            qr_expired: 'QR kedaluwarsa',
            low_accuracy: 'GPS kurang akurat (perlu ditinjau)',
            impossible_travel: 'Perpindahan tidak wajar',
            duplicate_selfie: 'Selfie berulang',
            wifi_mismatch: 'WiFi tidak cocok',
            reused_qr: 'QR dipakai ulang',
            missing_out: 'Belum absen pulang',
            off_schedule: 'Di luar jadwal',
        }[flag] ?? flag.replaceAll('_', ' ')
    );
}

export function relativeTime(value: string | null | undefined): string {
    const date = toDate(value);
    if (!date) return '—';
    const diff = Date.now() - date.getTime();
    const minutes = Math.round(diff / 60_000);
    if (Math.abs(minutes) < 1) return 'baru saja';
    if (minutes < 60) return `${minutes} mnt lalu`;
    const hours = Math.round(minutes / 60);
    if (hours < 24) return `${hours} jam lalu`;
    const days = Math.round(hours / 24);
    if (days === 1) return 'kemarin';
    if (days < 7) return `${days} hari lalu`;
    return formatDate(date, { day: 'numeric', month: 'short' });
}

export function todayIso(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: companyTimezone(),
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
}

export function currentMonth(): string {
    return todayIso().slice(0, 7);
}

export function greeting(): string {
    const hour = Number(new Intl.DateTimeFormat('en-GB', { timeZone: companyTimezone(), hour: '2-digit', hour12: false }).format(new Date()));
    if (hour < 11) return 'Selamat pagi';
    if (hour < 15) return 'Selamat siang';
    if (hour < 19) return 'Selamat sore';
    return 'Selamat malam';
}

export function percent(value: number | null | undefined, digits = 0): string {
    return `${Number(value ?? 0).toLocaleString('id-ID', { maximumFractionDigits: digits, minimumFractionDigits: 0 })}%`;
}

export function clamp(value: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, value));
}

/** Great-circle distance in metres. Mirrors the server-side haversine check. */
export function haversineMeters(lat1: number, lon1: number, lat2: number, lon2: number): number {
    const radius = 6_371_000;
    const toRad = (value: number) => (value * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
    return radius * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

export function formatDistance(meters: number | null | undefined): string {
    if (meters === null || meters === undefined || Number.isNaN(meters)) return '—';
    if (meters < 1000) return `${Math.round(meters)} m`;
    return `${(meters / 1000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} km`;
}

export function formatCountdown(target: string | Date | null | undefined, now: Date = new Date()): string {
    const date = toDate(target);
    if (!date) return '—';
    const diff = date.getTime() - now.getTime();
    const minutes = Math.ceil(Math.abs(diff) / 60_000);
    if (minutes < 1) return 'kurang dari 1 mnt';
    if (minutes < 60) return `${minutes} mnt`;
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    if (hours < 24) return rest === 0 ? `${hours} jam` : `${hours} jam ${rest} mnt`;
    const days = Math.floor(hours / 24);
    const restHours = hours % 24;
    return restHours === 0 ? `${days} hari` : `${days} hari ${restHours} jam`;
}

export function shiftProgress(startAt: string | null | undefined, endAt: string | null | undefined, now: Date = new Date()): number {
    const start = toDate(startAt);
    const end = toDate(endAt);
    if (!start || !end) return 0;
    return clamp(((now.getTime() - start.getTime()) / (end.getTime() - start.getTime())) * 100, 0, 100);
}

export function plural(count: number, singular: string, pluralForm = `${singular}`): string {
    return `${count.toLocaleString('id-ID')} ${count === 1 ? singular : pluralForm}`;
}

export function classForTone(tone: Tone): string {
    return toneClass(tone);
}

export function progressTone(percentValue: number): 'success' | 'warning' | 'danger' {
    if (percentValue >= 90) return 'success';
    if (percentValue >= 75) return 'warning';
    return 'danger';
}

export function dateRangeLabel(from: string, to: string): string {
    if (from === to) return formatWorkDate(from, { day: 'numeric', month: 'long', year: 'numeric' });
    const sameMonth = from.slice(0, 7) === to.slice(0, 7);
    if (sameMonth) {
        return `${formatWorkDate(from, { day: 'numeric' })} – ${formatWorkDate(to, { day: 'numeric', month: 'long', year: 'numeric' })}`;
    }
    return `${formatWorkDate(from)} – ${formatWorkDate(to)}`;
}

/* ------------------------------------------------------------------ */
/* Crypto helpers (used by the PWA punch flow)                         */
/* ------------------------------------------------------------------ */

export function randomUuid(): string {
    if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
        return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const rand = (Math.random() * 16) | 0;
        const value = char === 'x' ? rand : (rand & 0x3) | 0x8;
        return value.toString(16);
    });
}

async function digest(algorithm: 'SHA-256' | 'HMAC', key: string | null, message: string): Promise<ArrayBuffer> {
    const encoder = new TextEncoder();
    if (algorithm === 'SHA-256') {
        return crypto.subtle.digest('SHA-256', encoder.encode(message));
    }
    const cryptoKey = await crypto.subtle.importKey('raw', encoder.encode(key ?? ''), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
    return crypto.subtle.sign('HMAC', cryptoKey, encoder.encode(message));
}

function bufferToHex(buffer: ArrayBuffer): string {
    return Array.from(new Uint8Array(buffer))
        .map((byte) => byte.toString(16).padStart(2, '0'))
        .join('');
}

export async function sha256Hex(message: string): Promise<string> {
    return bufferToHex(await digest('SHA-256', null, message));
}

export async function hmacHex(secret: string, message: string): Promise<string> {
    return bufferToHex(await digest('HMAC', secret, message));
}

export function punchCanonical(input: {
    idempotencyKey: string;
    type: string;
    punchedAt: string;
    latitude: number | string;
    longitude: number | string;
    accuracyM: number | string | null | undefined;
}): string {
    const lat = typeof input.latitude === 'number' ? input.latitude.toFixed(7) : String(input.latitude);
    const lon = typeof input.longitude === 'number' ? input.longitude.toFixed(7) : String(input.longitude);
    const acc = input.accuracyM !== null && input.accuracyM !== undefined ? String(Math.round(Number(input.accuracyM))) : '';

    return [input.idempotencyKey, input.type, input.punchedAt, lat, lon, acc].join('|');
}

export function readXsrfCookie(): string {
    if (typeof document === 'undefined') return '';
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export function readCsrfToken(): string {
    if (typeof document === 'undefined') return '';
    const xsrf = readXsrfCookie();
    if (xsrf) return xsrf;
    const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
    return meta?.content ?? '';
}

export function csrfHeaders(): Record<string, string> {
    if (typeof document === 'undefined') return {};
    const xsrf = readXsrfCookie();
    if (xsrf) {
        return { 'X-XSRF-TOKEN': xsrf };
    }
    const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    return meta ? { 'X-CSRF-TOKEN': meta } : {};
}

export { cn };
