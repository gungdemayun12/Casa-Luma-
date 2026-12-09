import { EmptyState } from '@/components/hadir/empty-state';
import { Field, FilterBar, FilterField, InlineAlert, NativeSelect, TextInput } from '@/components/hadir/filters';
import { LocationMap, parseCoordinates } from '@/components/hadir/location-map';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/hadir';
import { confirmAction } from '@/utils/swal';
import { Head, useForm } from '@inertiajs/react';
import { Crosshair, MapPin, Pencil, QrCode, Radio, UsersRound, Wifi } from 'lucide-react';
import QRCode from 'qrcode';
import { FormEvent, useEffect, useRef, useState } from 'react';

interface Location {
    id: number;
    name: string;
    address: string | null;
    latitude: number | null;
    longitude: number | null;
    radius_m: number;
    mode: string;
    wifi_ssid: string | null;
    wifi_bssid: string | null;
    is_active: boolean;
    employees_count: number;
}

interface LocationForm {
    [key: string]: string | boolean;
    name: string;
    address: string;
    latitude: string;
    longitude: string;
    radius_m: string;
    mode: string;
    wifi_ssid: string;
    wifi_bssid: string;
    is_active: boolean;
}

const MODES: Record<string, { label: string; hint: string }> = {
    gps_only: { label: 'GPS saja', hint: 'Paling sederhana. Cocok untuk lokasi lapangan.' },
    gps_and_qr: { label: 'GPS + QR', hint: 'Karyawan memindai QR di lokasi setelah GPS tervalidasi.' },
    gps_qr_and_wifi: { label: 'GPS + QR + WiFi', hint: 'Validasi berlapis untuk lokasi dengan risiko tinggi.' },
};

function modeLabel(mode: string): string {
    return MODES[mode]?.label ?? mode;
}

export default function Locations({ locations, canManage }: { locations: Location[]; canManage: boolean }) {
    const [search, setSearch] = useState('');
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<Location | null>(null);
    const [qrOpen, setQrOpen] = useState(false);
    const [qrTarget, setQrTarget] = useState<Location | null>(null);
    const [qrImage, setQrImage] = useState('');
    const [qrToken, setQrToken] = useState('');
    const [qrExpires, setQrExpires] = useState('');
    const [qrLoading, setQrLoading] = useState(false);
    const [qrError, setQrError] = useState('');

    const form = useForm<LocationForm>({
        name: '',
        address: '',
        latitude: '',
        longitude: '',
        radius_m: '120',
        mode: 'gps_only',
        wifi_ssid: '',
        wifi_bssid: '',
        is_active: true,
    });

    const filtered = locations.filter((location) => {
        const term = search.trim().toLowerCase();
        if (!term) return true;
        return location.name.toLowerCase().includes(term) || (location.address ?? '').toLowerCase().includes(term);
    });

    const openForm = (location?: Location) => {
        setEditing(location ?? null);
        form.setData({
            name: location?.name ?? '',
            address: location?.address ?? '',
            latitude: location?.latitude != null ? String(location.latitude) : '',
            longitude: location?.longitude != null ? String(location.longitude) : '',
            radius_m: String(location?.radius_m ?? 120),
            mode: location?.mode ?? 'gps_only',
            wifi_ssid: location?.wifi_ssid ?? '',
            wifi_bssid: location?.wifi_bssid ?? '',
            is_active: location?.is_active ?? true,
        });
        form.clearErrors();
        setFormOpen(true);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setFormOpen(false) };
        if (editing) form.put(`/locations/${editing.id}`, options);
        else form.post('/locations', options);
    };

    const [positionBusy, setPositionBusy] = useState(false);
    const [addressBusy, setAddressBusy] = useState(false);
    const [locationMessage, setLocationMessage] = useState('');
    const [accuracy, setAccuracy] = useState<number | null>(null);
    const requestVersion = useRef(0);
    const addressRequest = useRef<AbortController | null>(null);
    const cancelLookup = () => {
        requestVersion.current++;
        addressRequest.current?.abort();
        setPositionBusy(false);
        setAddressBusy(false);
    };
    useEffect(() => {
        requestVersion.current++;
        addressRequest.current?.abort();
        setPositionBusy(false);
        setAddressBusy(false);
        setLocationMessage('');
        setAccuracy(null);
        const versionRef = requestVersion;
        const controllerRef = addressRequest;
        return () => {
            versionRef.current++;
            controllerRef.current?.abort();
        };
    }, [formOpen]);

    const lookupAddress = async (latitude: string, longitude: string, version: number) => {
        const controller = new AbortController();
        addressRequest.current = controller;
        setAddressBusy(true);
        setLocationMessage('Mencari alamat dari OpenStreetMap...');
        try {
            const query = new URLSearchParams({ latitude, longitude });
            const response = await fetch(`/locations/reverse-geocode?${query}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            const result = await response.json();
            if (!response.ok || typeof result.address !== 'string') throw new Error(result.message || 'Alamat tidak dapat ditemukan.');
            if (version !== requestVersion.current) return;
            form.setData((previous) => ({ ...previous, address: result.address }));
            setLocationMessage('Alamat diisi dari OpenStreetMap / Nominatim. Periksa kembali sebelum menyimpan.');
        } catch (error) {
            if (version !== requestVersion.current) return;
            setLocationMessage(
                `${error instanceof Error ? error.message : 'Pencarian alamat gagal.'} Koordinat dan alamat sebelumnya tetap dipertahankan.`,
            );
        } finally {
            if (version === requestVersion.current) setAddressBusy(false);
        }
    };
    const changeCoordinates = (latitude: string, longitude: string) => {
        cancelLookup();
        setAccuracy(null);
        setLocationMessage('Titik diubah. Gunakan Cari alamat untuk memperbarui alamat.');
        form.setData((previous) => ({ ...previous, latitude, longitude }));
    };
    const useCurrentPosition = () => {
        cancelLookup();
        if (!window.isSecureContext || !navigator.geolocation) {
            setLocationMessage('GPS memerlukan HTTPS atau localhost dan browser yang mendukung lokasi. Isi koordinat manual.');
            return;
        }
        const version = requestVersion.current;
        setPositionBusy(true);
        setAccuracy(null);
        setLocationMessage('Meminta posisi perangkat...');
        navigator.geolocation.getCurrentPosition(
            (position) => {
                if (version !== requestVersion.current) return;
                const latitude = position.coords.latitude.toFixed(6),
                    longitude = position.coords.longitude.toFixed(6);
                form.setData((previous) => ({ ...previous, latitude, longitude }));
                setAccuracy(position.coords.accuracy);
                setPositionBusy(false);
                void lookupAddress(latitude, longitude, version);
            },
            (error) => {
                if (version !== requestVersion.current) return;
                setPositionBusy(false);
                setLocationMessage(
                    error.code === 1
                        ? 'Izin lokasi ditolak. Izinkan lokasi di browser atau isi koordinat manual.'
                        : error.code === 3
                          ? 'Waktu pencarian GPS habis. Coba lagi di area terbuka atau isi manual.'
                          : 'Posisi perangkat tidak tersedia. Periksa GPS atau isi koordinat manual.',
                );
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    };

    const openQr = async (location: Location) => {
        setQrTarget(location);
        setQrOpen(true);
        setQrLoading(true);
        setQrError('');
        setQrImage('');
        try {
            const response = await fetch(`/locations/${location.id}/qr-token`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Gagal membuat token QR.');
            const data = (await response.json()) as { token: string; expires_at: string };
            const image = await QRCode.toDataURL(JSON.stringify({ type: 'hadir-location', token: data.token }), {
                margin: 1,
                width: 420,
                color: { dark: '#123a2f', light: '#ffffff' },
            });
            setQrToken(data.token);
            setQrExpires(data.expires_at);
            setQrImage(image);
        } catch {
            setQrError('Token QR tidak dapat dibuat. Periksa koneksi lalu coba lagi.');
        } finally {
            setQrLoading(false);
        }
    };

    const activeCount = locations.filter((location) => location.is_active).length;

    return (
        <AppLayout breadcrumbs={[{ title: 'Lokasi kerja', href: '/locations' }]}>
            <Head title="Lokasi kerja" />
            <PageShell>
                <PageHeader
                    eyebrow="Organisasi"
                    title="Lokasi kerja"
                    description="Geofence, QR, dan WiFi menentukan apakah punch dianggap berada di lokasi yang sah."
                    actions={
                        canManage && (
                            <Button className="min-h-11" onClick={() => openForm()}>
                                <MapPin /> Tambah lokasi
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard label="Total lokasi" value={locations.length} icon={MapPin} hint="Seluruh titik kerja" />
                    <StatCard label="Lokasi aktif" value={activeCount} icon={Radio} hint="Dapat dipakai penjadwalan" tone="success" />
                    <StatCard
                        label="Karyawan ditempatkan"
                        value={locations.reduce((total, location) => total + location.employees_count, 0)}
                        icon={UsersRound}
                        hint="Penempatan pada lokasi"
                        tone="info"
                    />
                </div>

                <FilterBar onSubmit={(event) => event.preventDefault()} onReset={() => setSearch('')}>
                    <FilterField label="Cari lokasi" htmlFor="location-search" className="sm:max-w-sm">
                        <TextInput
                            id="location-search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Nama atau alamat"
                        />
                    </FilterField>
                    <p className="text-muted-foreground self-center text-[12px]">
                        {filtered.length} dari {locations.length} lokasi ditampilkan
                    </p>
                </FilterBar>

                {filtered.length === 0 ? (
                    <EmptyState
                        icon={MapPin}
                        title={locations.length === 0 ? 'Belum ada lokasi kerja' : 'Tidak ada lokasi yang cocok'}
                        description={
                            locations.length === 0
                                ? 'Tambahkan lokasi sebelum menempatkan karyawan dan menyusun jadwal.'
                                : 'Ubah kata kunci pencarian atau tambahkan lokasi baru.'
                        }
                    />
                ) : (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {filtered.map((location) => (
                            <SectionCard
                                key={location.id}
                                title={location.name}
                                description={location.address ?? 'Alamat belum diisi'}
                                actions={
                                    <>
                                        <StatusBadge tone={location.is_active ? 'success' : 'neutral'}>
                                            {location.is_active ? 'Aktif' : 'Nonaktif'}
                                        </StatusBadge>
                                        {canManage && (
                                            <Button size="sm" variant="outline" onClick={() => openQr(location)}>
                                                <QrCode /> QR
                                            </Button>
                                        )}
                                    </>
                                }
                            >
                                <dl className="grid grid-cols-2 gap-4 text-[12px] sm:grid-cols-4">
                                    <div>
                                        <dt className="text-muted-foreground">Radius</dt>
                                        <dd className="mono tabular mt-1 font-semibold">{location.radius_m} m</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Metode</dt>
                                        <dd className="mt-1 font-medium">{modeLabel(location.mode)}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Karyawan</dt>
                                        <dd className="mono tabular mt-1 font-semibold">{location.employees_count}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Koordinat</dt>
                                        <dd className="mono tabular mt-1 truncate text-[11px]">
                                            {location.latitude != null && location.longitude != null
                                                ? `${location.latitude}, ${location.longitude}`
                                                : 'Belum diisi'}
                                        </dd>
                                    </div>
                                </dl>
                                <div className="mt-4 flex flex-wrap items-center gap-3 border-t pt-3">
                                    {location.latitude != null && location.longitude != null && (
                                        <a
                                            className="inline-flex min-h-9 items-center gap-1.5 text-[12px] font-medium underline"
                                            href={`https://www.openstreetmap.org/?mlat=${location.latitude}&mlon=${location.longitude}#map=17/${location.latitude}/${location.longitude}`}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <Crosshair className="size-3.5" /> Buka peta
                                        </a>
                                    )}
                                    {location.wifi_ssid && (
                                        <span className="text-muted-foreground inline-flex items-center gap-1.5 text-[12px]">
                                            <Wifi className="size-3.5" /> {location.wifi_ssid}
                                        </span>
                                    )}
                                    {canManage && (
                                        <>
                                            <Button size="sm" variant="ghost" onClick={() => openForm(location)}>
                                                <Pencil /> Ubah
                                            </Button>
                                            {location.is_active && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    className="text-danger"
                                                    onClick={async () => {
                                                        const res = await confirmAction(
                                                            'Konfirmasi Nonaktifkan',
                                                            `Nonaktifkan ${location.name}?`,
                                                            'Ya, nonaktifkan',
                                                        );
                                                        if (res.isConfirmed) {
                                                            form.delete(`/locations/${location.id}`, { preserveScroll: true });
                                                        }
                                                    }}
                                                >
                                                    Nonaktifkan
                                                </Button>
                                            )}
                                        </>
                                    )}
                                </div>
                            </SectionCard>
                        ))}
                    </div>
                )}
            </PageShell>

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{editing ? 'Ubah lokasi kerja' : 'Tambah lokasi kerja'}</DialogTitle>
                        <DialogDescription>Gunakan koordinat dan radius yang benar agar punch tidak salah tolak.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <Field label="Nama lokasi" htmlFor="location-name" required error={form.errors.name}>
                            <TextInput
                                id="location-name"
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Alamat" htmlFor="location-address" error={form.errors.address}>
                            <TextInput
                                id="location-address"
                                value={form.data.address}
                                onChange={(event) => {
                                    cancelLookup();
                                    setLocationMessage('');
                                    form.setData('address', event.target.value);
                                }}
                            />
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Latitude" htmlFor="location-latitude" error={form.errors.latitude}>
                                <TextInput
                                    id="location-latitude"
                                    inputMode="decimal"
                                    value={form.data.latitude}
                                    onChange={(event) => changeCoordinates(event.target.value, form.data.longitude)}
                                    placeholder="-5.1478"
                                />
                            </Field>
                            <Field label="Longitude" htmlFor="location-longitude" error={form.errors.longitude}>
                                <TextInput
                                    id="location-longitude"
                                    inputMode="decimal"
                                    value={form.data.longitude}
                                    onChange={(event) => changeCoordinates(form.data.latitude, event.target.value)}
                                    placeholder="119.4327"
                                />
                            </Field>
                        </div>
                        <div className="space-y-3">
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    className="min-h-11"
                                    variant="outline"
                                    onClick={useCurrentPosition}
                                    disabled={positionBusy || addressBusy}
                                >
                                    <Crosshair /> {positionBusy ? 'Membaca GPS...' : 'Gunakan posisi saat ini'}
                                </Button>
                                <Button
                                    type="button"
                                    className="min-h-11"
                                    variant="outline"
                                    disabled={positionBusy || addressBusy || !parseCoordinates(form.data.latitude, form.data.longitude)}
                                    onClick={() => {
                                        cancelLookup();
                                        void lookupAddress(form.data.latitude, form.data.longitude, requestVersion.current);
                                    }}
                                >
                                    {addressBusy ? 'Mencari alamat...' : 'Cari alamat dari titik'}
                                </Button>
                            </div>
                            <p className="text-muted-foreground text-xs">
                                Peta dimuat dari OpenStreetMap. Tombol GPS atau Cari alamat mengirim koordinat ke Nominatim untuk mengisi alamat.
                                Perubahan baru disimpan saat Anda memilih Simpan lokasi.
                            </p>
                            <div role="status" aria-live="polite" className="space-y-1 text-xs">
                                {accuracy !== null && (
                                    <p className="font-medium">
                                        Akurasi GPS ±{Math.round(accuracy)} m
                                        {accuracy > Number(form.data.radius_m) ? ', melebihi radius geofence. Periksa titik di peta.' : ''}
                                    </p>
                                )}
                                {locationMessage && <p>{locationMessage}</p>}
                            </div>
                            {formOpen && (
                                <LocationMap
                                    latitude={form.data.latitude}
                                    longitude={form.data.longitude}
                                    radius={form.data.radius_m}
                                    onChange={changeCoordinates}
                                />
                            )}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Radius geofence (meter)"
                                htmlFor="location-radius"
                                required
                                error={form.errors.radius_m}
                                hint="Diizinkan 25 sampai 1.000 meter."
                            >
                                <TextInput
                                    id="location-radius"
                                    type="number"
                                    min={25}
                                    max={1000}
                                    value={form.data.radius_m}
                                    onChange={(event) => form.setData('radius_m', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Metode validasi" htmlFor="location-mode" required error={form.errors.mode}>
                                <NativeSelect
                                    id="location-mode"
                                    value={form.data.mode}
                                    onChange={(event) => form.setData('mode', event.target.value)}
                                >
                                    {Object.entries(MODES).map(([value, meta]) => (
                                        <option key={value} value={value}>
                                            {meta.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </div>
                        {Number(form.data.radius_m) > 0 && Number(form.data.radius_m) < 50 && (
                            <InlineAlert tone="warning" title="Radius berisiko">
                                Radius di bawah 50 meter berisiko menolak punch valid karena akurasi GPS di dalam gedung umumnya 20–50 meter.
                            </InlineAlert>
                        )}
                        <InlineAlert tone="info">{MODES[form.data.mode]?.hint}</InlineAlert>
                        {(form.data.mode === 'gps_qr_and_wifi' || form.data.wifi_ssid) && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label="SSID WiFi" htmlFor="location-ssid" error={form.errors.wifi_ssid} hint="Nama jaringan kantor.">
                                    <TextInput
                                        id="location-ssid"
                                        value={form.data.wifi_ssid}
                                        onChange={(event) => form.setData('wifi_ssid', event.target.value)}
                                    />
                                </Field>
                                <Field
                                    label="BSSID"
                                    htmlFor="location-bssid"
                                    error={form.errors.wifi_bssid}
                                    hint="Opsional, untuk validasi titik akses."
                                >
                                    <TextInput
                                        id="location-bssid"
                                        value={form.data.wifi_bssid}
                                        onChange={(event) => form.setData('wifi_bssid', event.target.value)}
                                    />
                                </Field>
                            </div>
                        )}
                        <label className="flex items-center gap-2 text-[13px]">
                            <input
                                type="checkbox"
                                className="accent-primary size-4"
                                checked={form.data.is_active}
                                onChange={(event) => form.setData('is_active', event.target.checked)}
                            />
                            Lokasi aktif dan dapat dipakai
                        </label>
                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setFormOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Menyimpan...' : 'Simpan lokasi'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={qrOpen} onOpenChange={setQrOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>QR absensi · {qrTarget?.name}</DialogTitle>
                        <DialogDescription>Tampilkan QR ini di lokasi. Token berumur pendek dan hanya berlaku untuk lokasi ini.</DialogDescription>
                    </DialogHeader>
                    {qrLoading && <p className="text-muted-foreground py-10 text-center text-sm">Membuat token QR...</p>}
                    {qrError && <InlineAlert tone="danger">{qrError}</InlineAlert>}
                    {qrImage && (
                        <div className="space-y-3">
                            <div className="mx-auto w-fit rounded-2xl border bg-white p-3">
                                <img src={qrImage} alt={`QR absensi ${qrTarget?.name}`} className="size-56" />
                            </div>
                            <p className="text-muted-foreground text-center text-[11px]">
                                Berlaku hingga <span className="mono text-foreground">{formatDateTime(qrExpires)}</span>
                            </p>
                            <details className="text-[11px]">
                                <summary className="text-muted-foreground cursor-pointer">Token mentah</summary>
                                <code className="mono bg-muted/50 mt-2 block rounded-lg border p-2 break-all">{qrToken}</code>
                            </details>
                        </div>
                    )}
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={() => setQrOpen(false)}>
                            Tutup
                        </Button>
                        {qrTarget && (
                            <Button type="button" onClick={() => void openQr(qrTarget)} disabled={qrLoading}>
                                Perbarui token
                            </Button>
                        )}
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
