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
import { formatDateTime } from '@/lib/hadir';
import { Paginator } from '@/types';
import { confirmAction } from '@/utils/swal';
import { Head, router } from '@inertiajs/react';
import { Laptop, MonitorSmartphone, ShieldOff, Smartphone, Tablet } from 'lucide-react';

interface Device {
    id: number;
    name: string;
    platform: string | null;
    employee: { id: number; name: string; employee_code: string } | null;
    last_seen_at: string | null;
    revoked_at: string | null;
    created_at: string | null;
    can_revoke: boolean;
}

const PLATFORM_META: Record<string, { label: string; icon: typeof Smartphone }> = {
    android: { label: 'Android', icon: Smartphone },
    ios: { label: 'iOS', icon: Smartphone },
    windows: { label: 'Windows', icon: Laptop },
    mac: { label: 'macOS', icon: Laptop },
    linux: { label: 'Linux', icon: Laptop },
    tablet: { label: 'Tablet', icon: Tablet },
    web: { label: 'Web', icon: MonitorSmartphone },
};

function platformMeta(platform: string | null) {
    if (!platform) return { label: 'Tidak diketahui', icon: MonitorSmartphone };
    return PLATFORM_META[platform.toLowerCase()] ?? { label: platform, icon: MonitorSmartphone };
}

export default function Devices({
    devices,
    filters,
    canRevoke,
    ownEmployeeId,
}: {
    devices: Paginator<Device>;
    filters: { search: string; status: string };
    canRevoke: boolean;
    ownEmployeeId: number | null;
}) {
    const active = devices.data.filter((device) => device.revoked_at === null).length;
    const revoked = devices.data.filter((device) => device.revoked_at !== null).length;
    const own = devices.data.filter((device) => device.employee?.id === ownEmployeeId).length;

    const revoke = async (device: Device) => {
        const res = await confirmAction(
            'Cabut Perangkat',
            `Cabut perangkat ${device.name}? Perangkat harus mendaftar ulang untuk dapat absen.`,
            'Ya, cabut',
        );
        if (res.isConfirmed) {
            router.post(`/devices/${device.id}/revoke`, {}, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Perangkat', href: '/devices' }]}>
            <Head title="Perangkat" />
            <PageShell>
                <PageHeader
                    eyebrow="Keamanan"
                    title="Perangkat terdaftar"
                    description="Setiap punch diverifikasi terhadap perangkat yang terdaftar. Cabut perangkat yang hilang atau tidak dikenal agar tidak dapat dipakai absen."
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard label="Perangkat aktif" value={active} icon={Smartphone} tone="success" hint="Pada halaman ini" />
                    <StatCard label="Dicabut" value={revoked} icon={ShieldOff} tone={revoked > 0 ? 'danger' : 'neutral'} hint="Tidak dapat absen" />
                    <StatCard
                        label="Perangkat saya"
                        value={own}
                        icon={MonitorSmartphone}
                        tone="info"
                        hint={ownEmployeeId ? 'Terhubung akun Anda' : 'Akun tanpa data karyawan'}
                    />
                </div>

                <FilterBar
                    onSubmit={(event) => {
                        event.preventDefault();
                        const data = new FormData(event.currentTarget);
                        const params: Record<string, string> = {};
                        data.forEach((value, key) => {
                            if (String(value)) params[key] = String(value);
                        });
                        router.get('/devices', params, { preserveState: true, preserveScroll: true });
                    }}
                    onReset={() => router.get('/devices', {}, { preserveState: true })}
                >
                    <FilterField label="Cari perangkat" htmlFor="device-search" className="sm:max-w-[260px]">
                        <TextInput id="device-search" name="search" defaultValue={filters.search} placeholder="Nama perangkat atau karyawan" />
                    </FilterField>
                    <FilterField label="Status" htmlFor="device-status">
                        <NativeSelect id="device-status" name="status" defaultValue={filters.status}>
                            <option value="">Semua status</option>
                            <option value="active">Aktif</option>
                            <option value="revoked">Dicabut</option>
                        </NativeSelect>
                    </FilterField>
                </FilterBar>

                <SectionCard
                    title={`${devices.total.toLocaleString('id-ID')} perangkat`}
                    description={
                        canRevoke ? 'Anda dapat mencabut perangkat mana pun pada cakupan Anda.' : 'Anda dapat mencabut perangkat milik sendiri.'
                    }
                    bleed
                >
                    {devices.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={MonitorSmartphone}
                                title="Belum ada perangkat terdaftar"
                                description="Perangkat muncul setelah karyawan membuka aplikasi absensi dan mendaftarkan perangkat."
                            />
                        </div>
                    ) : (
                        <ul className="divide-y">
                            {devices.data.map((device) => {
                                const meta = platformMeta(device.platform);
                                const Icon = meta.icon;
                                return (
                                    <li key={device.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="bg-muted text-muted-foreground flex size-9 shrink-0 items-center justify-center rounded-lg border">
                                                <Icon className="size-4" aria-hidden />
                                            </span>
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="truncate text-[13px] font-medium">{device.name}</p>
                                                    <span className="mono bg-muted rounded-md border px-1.5 py-0.5 text-[10px]">{meta.label}</span>
                                                    {device.employee?.id === ownEmployeeId && <StatusBadge tone="info">Perangkat saya</StatusBadge>}
                                                </div>
                                                <p className="text-muted-foreground mt-0.5 text-[11px]">
                                                    Terakhir aktif {device.last_seen_at ? formatDateTime(device.last_seen_at) : 'belum pernah'}
                                                    {device.created_at ? ` · terdaftar ${formatDateTime(device.created_at)}` : ''}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {device.employee ? (
                                                <PersonCell name={device.employee.name} detail={device.employee.employee_code} />
                                            ) : (
                                                <span className="text-muted-foreground text-[11px]">Tanpa karyawan</span>
                                            )}
                                            {device.revoked_at ? (
                                                <StatusBadge tone="danger">Dicabut</StatusBadge>
                                            ) : (
                                                <>
                                                    <StatusBadge tone="success">Aktif</StatusBadge>
                                                    {device.can_revoke && (
                                                        <Button size="sm" variant="outline" className="text-danger" onClick={() => revoke(device)}>
                                                            <ShieldOff /> Cabut
                                                        </Button>
                                                    )}
                                                </>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    <Pagination paginator={devices} label="perangkat" />
                </SectionCard>

                <p className="text-muted-foreground text-[11px]">
                    Maksimum perangkat per karyawan diatur di pengaturan sistem. Pencabutan tercatat di audit log.
                </p>
            </PageShell>
        </AppLayout>
    );
}
