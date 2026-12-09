import { csrfHeaders, hmacHex, punchCanonical, randomUuid } from '@/lib/hadir';

const TOKEN_KEY = 'hadir.device.token';
const DEVICE_KEY = 'hadir.device.id';
const NAME_KEY = 'hadir.device.name';

export interface StoredDevice {
    id: number | null;
    token: string;
    name: string | null;
}

export interface PunchAttempt {
    type: 'in' | 'out';
    latitude: number;
    longitude: number;
    accuracyM: number | null;
    selfie: Blob;
    qrToken: string | null;
    deviceToken: string;
    wifiSsid?: string | null;
}

export interface PunchSuccess {
    replayed: boolean;
    message: string;
    punch: {
        id: number;
        type: string;
        punched_at: string;
        trust_level: string;
        risk_flags: string[];
        distance_m: number | null;
    };
    day: {
        status: string;
        first_in_at: string | null;
        last_out_at: string | null;
        late_minutes: number;
        worked_minutes: number;
        overtime_minutes: number;
        trust_level: string;
        flags: string[];
    } | null;
    next_type: 'in' | 'out' | null;
}

export interface PunchFailure {
    status: number;
    message: string;
    code: string | null;
    retryable: boolean;
}

export class NetworkError extends Error {}

function jsonHeaders(): HeadersInit {
    return {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...csrfHeaders(),
    };
}

export function readStoredDevice(): StoredDevice | null {
    if (typeof localStorage === 'undefined') return null;
    const token = localStorage.getItem(TOKEN_KEY);
    if (!token) return null;
    const rawId = localStorage.getItem(DEVICE_KEY);
    return {
        token,
        id: rawId ? Number(rawId) : null,
        name: localStorage.getItem(NAME_KEY),
    };
}

export function storeDevice(device: { id: number; name: string; platform?: string | null }, token: string): StoredDevice {
    const name = device.name ?? 'Perangkat ini';
    if (typeof localStorage !== 'undefined') {
        localStorage.setItem(TOKEN_KEY, token);
        localStorage.setItem(DEVICE_KEY, String(device.id));
        localStorage.setItem(NAME_KEY, name);
    }
    return { id: device.id, token, name };
}

export function clearStoredDevice(): void {
    if (typeof localStorage === 'undefined') return;
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(DEVICE_KEY);
    localStorage.removeItem(NAME_KEY);
}

function guessDeviceName(): string {
    if (typeof navigator === 'undefined') return 'Perangkat ini';
    const ua = navigator.userAgent;
    if (/iPhone|iPad|iPod/i.test(ua)) return 'iPhone / iPad';
    if (/Android/i.test(ua)) return 'Perangkat Android';
    if (/Windows/i.test(ua)) return 'Windows';
    if (/Macintosh/i.test(ua)) return 'Mac';
    return 'Peramban web';
}

function guessPlatform(): string {
    if (typeof navigator === 'undefined') return 'web';
    const ua = navigator.userAgent;
    if (/Android/i.test(ua)) return 'android';
    if (/iPhone|iPad|iPod/i.test(ua)) return 'ios';
    if (/Windows/i.test(ua)) return 'windows';
    if (/Macintosh/i.test(ua)) return 'mac';
    if (/Linux/i.test(ua)) return 'linux';
    return 'web';
}

/**
 * Register this browser as an attendance device. The plain token is returned by
 * the server exactly once, so it is stored immediately.
 */
export async function registerDevice(): Promise<StoredDevice> {
    let response: Response;
    try {
        response = await fetch('/m/api/device', {
            method: 'POST',
            headers: { ...jsonHeaders(), 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: guessDeviceName(), platform: guessPlatform() }),
            credentials: 'same-origin',
        });
    } catch {
        throw new NetworkError('Tidak dapat menghubungi server untuk mendaftarkan perangkat.');
    }

    const payload = (await response.json().catch(() => ({}))) as {
        device?: { id: number; name: string; platform?: string | null };
        token?: string;
        message?: string;
    };

    if (!response.ok || !payload.device || !payload.token) {
        throw new Error(payload.message ?? 'Perangkat tidak dapat didaftarkan.');
    }

    return storeDevice(payload.device, payload.token);
}

export async function ensureDevice(): Promise<StoredDevice> {
    const stored = readStoredDevice();
    if (stored) return stored;
    return registerDevice();
}

export async function acceptConsent(): Promise<void> {
    let response: Response;
    try {
        response = await fetch('/m/api/consent', {
            method: 'POST',
            headers: { ...jsonHeaders(), 'Content-Type': 'application/json' },
            body: JSON.stringify({ accepted: true }),
            credentials: 'same-origin',
        });
    } catch {
        throw new NetworkError('Tidak dapat menyimpan persetujuan saat offline.');
    }
    if (!response.ok) {
        const payload = (await response.json().catch(() => ({}))) as { message?: string };
        throw new Error(payload.message ?? 'Persetujuan tidak dapat disimpan.');
    }
}

export interface PunchSendOptions {
    idempotencyKey: string;
    punchedAt: string;
    clientTime?: string;
}

/**
 * Send a punch to the server. Throws {@link NetworkError} only when the request
 * could not reach the server, which is the signal to queue offline.
 */
export async function sendPunch(attempt: PunchAttempt, options: PunchSendOptions): Promise<PunchSuccess> {
    const punchedAt = options.punchedAt;
    const latitude = attempt.latitude.toFixed(7);
    const longitude = attempt.longitude.toFixed(7);
    const accuracy = attempt.accuracyM;
    const canonical = punchCanonical({
        idempotencyKey: options.idempotencyKey,
        type: attempt.type,
        punchedAt,
        latitude,
        longitude,
        accuracyM: accuracy,
    });
    const signature = await hmacHex(attempt.deviceToken, canonical);

    const form = new FormData();
    form.append('type', attempt.type);
    form.append('idempotency_key', options.idempotencyKey);
    form.append('punched_at', punchedAt);
    form.append('client_time', options.clientTime ?? punchedAt);
    form.append('latitude', latitude);
    form.append('longitude', longitude);
    if (accuracy !== null) form.append('accuracy_m', String(Math.round(accuracy)));
    form.append('selfie', attempt.selfie, 'selfie.jpg');
    form.append('device_token', attempt.deviceToken);
    form.append('signature', signature);
    form.append('source', 'pwa');
    if (attempt.qrToken) form.append('qr_token', attempt.qrToken);
    if (attempt.wifiSsid) form.append('wifi_ssid', attempt.wifiSsid);

    let response: Response;
    try {
        response = await fetch('/m/api/punch', {
            method: 'POST',
            body: form,
            headers: jsonHeaders(),
            credentials: 'same-origin',
        });
    } catch {
        throw new NetworkError('Koneksi terputus. Punch akan disimpan di perangkat.');
    }

    const payload = (await response.json().catch(() => ({}))) as Partial<PunchSuccess> & {
        message?: string;
        error_code?: string;
    };

    if (!response.ok) {
        const failure: PunchFailure = {
            status: response.status,
            message: payload.message ?? 'Punch ditolak server.',
            code: payload.error_code ?? null,
            retryable: response.status >= 500 || response.status === 408 || response.status === 429,
        };
        throw Object.assign(new Error(failure.message), { punchFailure: failure });
    }

    return payload as PunchSuccess;
}

export function isPunchFailure(error: unknown): error is Error & { punchFailure: PunchFailure } {
    return typeof error === 'object' && error !== null && 'punchFailure' in error;
}

export function newPunchId(): string {
    return randomUuid();
}
