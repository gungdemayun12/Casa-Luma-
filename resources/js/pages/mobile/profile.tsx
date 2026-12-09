import { InlineAlert } from '@/components/hadir/filters';
import { PageShell } from '@/components/hadir/page-header';
import { PersonAvatar } from '@/components/hadir/person';
import { SectionCard } from '@/components/hadir/section-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import MobileLayout from '@/layouts/mobile-layout';
import { csrfHeaders, formatDateTime } from '@/lib/hadir';
import { clearStoredDevice, readStoredDevice } from '@/lib/punch-client';
import { confirmAction } from '@/utils/swal';
import { Head, Link, router } from '@inertiajs/react';
import {
    Bell,
    CheckCircle2,
    ClipboardCheck,
    Fingerprint,
    KeyRound,
    Laptop,
    LogOut,
    MonitorSmartphone,
    Settings,
    ShieldCheck,
    ShieldOff,
    Smartphone,
} from 'lucide-react';
import { useState } from 'react';

interface DeviceItem {
    id: number;
    name: string;
    platform: string | null;
    last_seen_at: string | null;
    revoked_at: string | null;
}

const PLATFORM_LABEL: Record<string, string> = {
    android: 'Android',
    ios: 'iOS',
    windows: 'Windows',
    mac: 'macOS',
    linux: 'Linux',
    web: 'Web',
};

function platformIcon(platform: string | null) {
    if (platform === 'android' || platform === 'ios') return Smartphone;
    if (platform === 'windows' || platform === 'mac' || platform === 'linux') return Laptop;
    return MonitorSmartphone;
}

export default function MobileProfile({
    employee,
    user,
    devices,
    consent,
    maxDevices,
}: {
    employee: {
        id: number;
        name: string;
        employee_code: string;
        email: string | null;
        phone: string | null;
        department: string | null;
        position: string | null;
        work_location: string | null;
    };
    user: { id: number; name: string; email: string; email_verified_at: string | null; mfa_confirmed_at: string | null };
    devices: DeviceItem[];
    consent: { required: boolean; version: string; accepted_at: string | null };
    maxDevices: number;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [consentLoading, setConsentLoading] = useState(false);
    const [consentError, setConsentError] = useState<string | null>(null);
    const stored = readStoredDevice();
    const active = devices.filter((device) => device.revoked_at === null);

    const acceptConsent = async () => {
        setConsentLoading(true);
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
            router.reload({ only: ['consent'] });
        } catch (caught) {
            setConsentError(caught instanceof Error ? caught.message : 'Persetujuan tidak dapat disimpan.');
        } finally {
            setConsentLoading(false);
        }
    };

    const revoke = async (device: DeviceItem) => {
        const res = await confirmAction(
            'Cabut Perangkat',
            `Cabut perangkat "${device.name}"? Perangkat harus didaftarkan ulang untuk dapat absen.`,
            'Ya, cabut',
        );
        if (!res.isConfirmed) return;
        setBusy(true);
        setError(null);
        try {
            const response = await fetch(`/m/api/devices/${device.id}/revoke`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...csrfHeaders(),
                },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                const payload = (await response.json().catch(() => ({}))) as { message?: string };
                throw new Error(payload.message ?? 'Perangkat tidak dapat dicabut.');
            }
            if (stored?.id === device.id) clearStoredDevice();
            router.reload({ only: ['devices'] });
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : 'Perangkat tidak dapat dicabut.');
        } finally {
            setBusy(false);
        }
    };

    const logout = () => {
        router.post('/logout');
    };

    return (
        <MobileLayout title="Profil">
            <Head title="Profil" />
            <PageShell className="gap-4 px-0 pt-0 pb-0">
                <header className="surface flex items-start gap-3 p-4">
                    <PersonAvatar name={employee.name} size="lg" />
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-[17px] leading-tight font-semibold">{employee.name}</p>
                        <p className="text-muted-foreground mono mt-0.5 text-[11px]">{employee.employee_code}</p>
                        <p className="text-muted-foreground mt-1 text-[11px]">
                            {[employee.department, employee.position].filter(Boolean).join(' · ') || 'Tanpa departemen'}
                        </p>
                        <div className="mt-2 flex flex-wrap gap-2">
                            <StatusBadge tone={user.mfa_confirmed_at ? 'success' : 'warning'} dot={false}>
                                <ShieldCheck className="size-3" aria-hidden /> MFA {user.mfa_confirmed_at ? 'aktif' : 'belum aktif'}
                            </StatusBadge>
                            {employee.work_location && (
                                <StatusBadge tone="info" dot={false}>
                                    {employee.work_location}
                                </StatusBadge>
                            )}
                        </div>
                    </div>
                </header>

                {!consent.required ? (
                    <div className="surface flex items-start gap-2.5 p-3.5">
                        <CheckCircle2 className="text-success mt-0.5 size-4 shrink-0" aria-hidden />
                        <div>
                            <p className="text-[12px] font-semibold">Persetujuan privasi tercatat</p>
                            <p className="text-muted-foreground text-[11px]">
                                Versi {consent.version}
                                {consent.accepted_at ? ` · ${formatDateTime(consent.accepted_at)}` : ''}. Data lokasi, selfie, dan perangkat dipakai
                                untuk absensi.
                            </p>
                        </div>
                    </div>
                ) : (
                    <InlineAlert tone="warning" title="Persetujuan privasi diperlukan">
                        <p>Anda belum menyetujui pemrosesan data absensi versi {consent.version}. Absen dinonaktifkan sampai persetujuan disimpan.</p>
                        {consentError && <p className="mt-1 font-medium">{consentError}</p>}
                        <Button size="sm" className="mt-2" onClick={() => void acceptConsent()} disabled={consentLoading}>
                            <ShieldCheck /> {consentLoading ? 'Menyimpan...' : 'Setujui sekarang'}
                        </Button>
                    </InlineAlert>
                )}

                <SectionCard
                    title={`Perangkat (${active.length}/${maxDevices})`}
                    description="Perangkat aktif dapat menandatangani punch. Cabut perangkat yang hilang atau tidak dikenal."
                    bleed
                >
                    {error && (
                        <div className="p-4 pb-0">
                            <InlineAlert tone="danger">{error}</InlineAlert>
                        </div>
                    )}
                    {devices.length === 0 ? (
                        <p className="text-muted-foreground px-4 py-6 text-center text-[12px]">Belum ada perangkat terdaftar.</p>
                    ) : (
                        <ul className="divide-y">
                            {devices.map((device) => {
                                const Icon = platformIcon(device.platform);
                                const isCurrent = stored?.id === device.id;
                                return (
                                    <li key={device.id} className="flex items-center justify-between gap-3 px-4 py-3">
                                        <div className="flex min-w-0 items-center gap-2.5">
                                            <span className="bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-lg border">
                                                <Icon className="size-4" aria-hidden />
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-[12px] font-medium">
                                                    {device.name}
                                                    {isCurrent && <span className="text-primary ml-1 text-[10px] font-semibold">(ini)</span>}
                                                </p>
                                                <p className="text-muted-foreground text-[10px]">
                                                    {PLATFORM_LABEL[device.platform ?? ''] ?? device.platform ?? 'Web'}
                                                    {device.last_seen_at ? ` · ${formatDateTime(device.last_seen_at)}` : ' · belum aktif'}
                                                </p>
                                            </div>
                                        </div>
                                        {device.revoked_at ? (
                                            <StatusBadge tone="danger">Dicabut</StatusBadge>
                                        ) : (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => void revoke(device)}
                                                disabled={busy}
                                                className="text-danger"
                                            >
                                                <ShieldOff /> Cabut
                                            </Button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Akun" bleed>
                    <ul className="divide-y">
                        <ProfileRow
                            icon={KeyRound}
                            label="Email"
                            value={user.email}
                            hint={user.email_verified_at ? 'Terverifikasi' : 'Belum diverifikasi'}
                            tone={user.email_verified_at ? 'success' : 'warning'}
                        />
                        <ProfileRow
                            icon={Fingerprint}
                            label="Autentikasi dua faktor"
                            value={user.mfa_confirmed_at ? 'Aktif' : 'Belum aktif'}
                            hint={user.mfa_confirmed_at ? formatDateTime(user.mfa_confirmed_at) : 'Wajib untuk peran istimewa'}
                            tone={user.mfa_confirmed_at ? 'success' : 'warning'}
                        />
                        <ProfileRow icon={Smartphone} label="Telepon" value={employee.phone ?? '—'} />
                        <ProfileRow
                            icon={MonitorSmartphone}
                            label="Lokasi kerja"
                            value={employee.work_location ?? '—'}
                            hint={`Kode ${employee.employee_code}`}
                        />
                    </ul>
                </SectionCard>

                <SectionCard title="Tautan" bleed>
                    <ul className="divide-y">
                        <LinkRow href="/notifications" icon={Bell} label="Notifikasi" />
                        <LinkRow href="/settings/profile" icon={Settings} label="Ubah profil" />
                        <LinkRow href="/settings/password" icon={KeyRound} label="Ubah kata sandi" />
                        <LinkRow href="/corrections" icon={ClipboardCheck} label="Koreksi absensi" />
                    </ul>
                </SectionCard>

                <Button variant="outline" className="min-h-11 w-full" onClick={logout}>
                    <LogOut /> Keluar dari akun
                </Button>

                <p className="text-muted-foreground px-1 text-[10px] leading-relaxed">
                    Token perangkat disimpan di penyimpanan peramban, bukan di cookie sesi. PWA tidak memiliki secure enclave seperti aplikasi native;
                    jangan pakai perangkat bersama untuk absen.
                </p>
            </PageShell>
        </MobileLayout>
    );
}

function ProfileRow({
    icon: Icon,
    label,
    value,
    hint,
    tone,
}: {
    icon: typeof KeyRound;
    label: string;
    value: string;
    hint?: string;
    tone?: 'success' | 'warning';
}) {
    return (
        <li className="flex items-center gap-3 px-4 py-3">
            <span className="bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-lg border">
                <Icon className="size-4" aria-hidden />
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-muted-foreground text-[10px] tracking-wide uppercase">{label}</p>
                <p className="truncate text-[12px] font-medium">{value}</p>
                {hint && <p className={tone === 'warning' ? 'text-warning text-[10px]' : 'text-muted-foreground text-[10px]'}>{hint}</p>}
            </div>
        </li>
    );
}

function LinkRow({ href, icon: Icon, label }: { href: string; icon: typeof Bell; label: string }) {
    return (
        <li>
            <Link href={href} className="hover:bg-accent/40 flex items-center gap-3 px-4 py-3 transition-colors">
                <span className="bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-lg border">
                    <Icon className="size-4" aria-hidden />
                </span>
                <span className="flex-1 text-[12px] font-medium">{label}</span>
                <span className="text-muted-foreground text-[11px]">Buka</span>
            </Link>
        </li>
    );
}
