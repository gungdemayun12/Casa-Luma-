import { Field, InlineAlert, NativeSelect, TextInput } from '@/components/hadir/filters';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { useLocationAddress } from '@/hooks/use-location-address';
import AppLayout from '@/layouts/app-layout';
import { Head, router, useForm } from '@inertiajs/react';
import { Cpu, Globe2, LockKeyhole, MapPin, Save, ShieldCheck, Wallet } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Role {
    id: number;
    name: string;
    permissions: string[];
    users_count: number;
    locked: boolean;
}

interface PermissionGroup {
    group: string;
    items: { name: string; label: string }[];
}

interface Props {
    company: { id: number; name: string; address: string | null; timezone: string } | null;
    settings: Record<string, Record<string, string | number | boolean | null>>;
    payroll: {
        hours_per_day: number;
        late_factor: number;
        overtime_weekday_factor: number;
        overtime_holiday_factor: number;
        overtime_day_off_factor: number;
        rounding: number;
        attendance_allowance: number;
        late_threshold_minutes: number;
    };
    roles: Role[];
    permissionGroups: PermissionGroup[];
    stats: { users: number; active_users: number; timezones: string[] };
    canManageRoles: boolean;
}

const FIELD_CONFIG: { key: string; label: string; hint?: string; group: string; type: 'number' | 'text' }[] = [
    { key: 'default_radius_m', label: 'Radius geofence bawaan (meter)', group: 'attendance', type: 'number' },
    {
        key: 'default_late_tolerance_minutes',
        label: 'Toleransi telat bawaan (menit)',
        hint: 'Absen lewat tetap diterima dan dicatat. Contoh 10 menit: masuk pukul 09.10 masih tepat waktu, 09.11 dihitung telat.',
        group: 'attendance',
        type: 'number',
    },
    {
        key: 'default_early_leave_tolerance_minutes',
        label: 'Toleransi pulang cepat bawaan (menit)',
        hint: 'Pulang lebih awal dari jam shift dalam batas ini tidak dihitung pulang cepat.',
        group: 'attendance',
        type: 'number',
    },
    {
        key: 'default_overtime_tolerance_minutes',
        label: 'Toleransi lembur bawaan (menit)',
        hint: 'Menit setelah jam pulang yang belum dihitung sebagai lembur.',
        group: 'attendance',
        type: 'number',
    },
    {
        key: 'absent_after_minutes',
        label: 'Tandai absen setelah (menit)',
        hint: 'Bila belum ada absen masuk sampai batas ini setelah jam shift, hari dapat ditandai alpa. 120 menit = pukul 11.00 untuk shift 09.00.',
        group: 'attendance',
        type: 'number',
    },
    {
        key: 'punch_window_before_minutes',
        label: 'Jendela punch sebelum shift (menit)',
        hint: 'Absen masuk sudah diterima berapa menit sebelum shift. 120 menit = mulai pukul 07.00 untuk shift 09.00.',
        group: 'attendance',
        type: 'number',
    },
    {
        key: 'punch_window_after_minutes',
        label: 'Jendela punch setelah shift (menit)',
        hint: 'Batas absen setelah shift berakhir. 240 menit = sampai pukul 21.00. Nilai ini juga membatasi absen pulang, jadi jangan dikecilkan hanya untuk membatasi absen masuk.',
        group: 'attendance',
        type: 'number',
    },
    { key: 'clock_skew_max_seconds', label: 'Batas selisih jam perangkat (detik)', group: 'attendance', type: 'number' },
    { key: 'qr_token_ttl_seconds', label: 'Masa berlaku token QR (detik)', group: 'attendance', type: 'number' },
    { key: 'low_accuracy_threshold_m', label: 'Ambang akurasi GPS rendah (meter)', group: 'attendance', type: 'number' },
    { key: 'minimum_overtime_minutes', label: 'Minimum lembur (menit)', group: 'attendance', type: 'number' },
    { key: 'correction_window_days', label: 'Batas pengajuan koreksi (hari)', group: 'attendance', type: 'number' },
    { key: 'max_devices_per_employee', label: 'Maksimum perangkat per karyawan', group: 'device', type: 'number' },
    { key: 'max_offline_punches', label: 'Maksimum punch offline', group: 'offline', type: 'number' },
    { key: 'offline_queue_ttl_hours', label: 'Masa simpan antrean offline (jam)', group: 'offline', type: 'number' },
    { key: 'selfie_retention_days', label: 'Masa simpan selfie (hari)', group: 'privacy', type: 'number' },
    { key: 'data_consent_version', label: 'Versi persetujuan data', group: 'privacy', type: 'text' },
];

const GROUP_META: Record<string, { title: string; description: string; icon: typeof ShieldCheck }> = {
    attendance: { title: 'Kebijakan absensi', description: 'Geofence, toleransi, jendela punch, dan koreksi.', icon: ShieldCheck },
    device: { title: 'Perangkat', description: 'Pembatasan perangkat terdaftar.', icon: Cpu },
    offline: { title: 'Mode offline', description: 'Batas antrean punch saat koneksi terputus.', icon: Globe2 },
    privacy: { title: 'Privasi', description: 'Retensi selfie dan versi persetujuan data.', icon: LockKeyhole },
};

export default function SettingsIndex({ company, settings, payroll, roles, permissionGroups, stats, canManageRoles }: Props) {
    const initialSettings = Object.values(settings).reduce<Record<string, string | number>>((accumulator, group) => {
        Object.entries(group).forEach(([key, value]) => {
            accumulator[key] = typeof value === 'number' ? value : String(value ?? '');
        });
        return accumulator;
    }, {});

    const [settingValues, setSettingValues] = useState<Record<string, string | number>>(initialSettings);
    const [savingSettings, setSavingSettings] = useState(false);
    const [rolePermissions, setRolePermissions] = useState<Record<number, string[]>>(() =>
        Object.fromEntries(roles.map((role) => [role.id, [...role.permissions]])),
    );
    const [savingRole, setSavingRole] = useState<number | null>(null);

    const { useCurrentPosition, isBusy, message } = useLocationAddress({
        onAddressFound: (address) => companyForm.setData('company_address', address),
    });

    const companyForm = useForm({
        company_name: company?.name ?? '',
        company_address: company?.address ?? '',
        timezone: company?.timezone ?? 'Asia/Makassar',
    });

    const payrollForm = useForm({
        hours_per_day: String(payroll.hours_per_day),
        late_factor: String(payroll.late_factor),
        overtime_weekday_factor: String(payroll.overtime_weekday_factor),
        overtime_holiday_factor: String(payroll.overtime_holiday_factor),
        overtime_day_off_factor: String(payroll.overtime_day_off_factor),
        rounding: String(payroll.rounding),
        attendance_allowance: String(payroll.attendance_allowance),
        late_threshold_minutes: String(payroll.late_threshold_minutes),
    });

    const saveCompany = (event: FormEvent) => {
        event.preventDefault();
        setSavingSettings(true);
        router.put(
            '/settings/system',
            {
                company_name: companyForm.data.company_name,
                company_address: companyForm.data.company_address,
                timezone: companyForm.data.timezone,
                settings: settingValues,
            },
            {
                preserveScroll: true,
                onSuccess: () => companyForm.setDefaults(),
                onFinish: () => setSavingSettings(false),
            },
        );
    };

    const savePayroll = (event: FormEvent) => {
        event.preventDefault();
        payrollForm.put('/settings/payroll', { preserveScroll: true });
    };

    const togglePermission = (roleId: number, permission: string) => {
        setRolePermissions((current) => {
            const list = current[roleId] ?? [];
            return {
                ...current,
                [roleId]: list.includes(permission) ? list.filter((item) => item !== permission) : [...list, permission],
            };
        });
    };

    const toggleGroup = (roleId: number, group: PermissionGroup, selectAll: boolean) => {
        setRolePermissions((current) => {
            const list = new Set(current[roleId] ?? []);
            group.items.forEach((item) => {
                if (selectAll) list.add(item.name);
                else list.delete(item.name);
            });
            return { ...current, [roleId]: [...list] };
        });
    };

    const saveRole = (role: Role) => {
        setSavingRole(role.id);
        router.put(
            `/settings/roles/${role.id}`,
            { permissions: rolePermissions[role.id] ?? [] },
            { preserveScroll: true, onFinish: () => setSavingRole(null) },
        );
    };

    const timezones = stats.timezones;
    const settingGroup = (group: string) =>
        FIELD_CONFIG.filter((field) => field.group === group).filter((field) => Object.prototype.hasOwnProperty.call(settingValues, field.key));

    return (
        <AppLayout breadcrumbs={[{ title: 'Pengaturan', href: '/settings/system' }]}>
            <Head title="Pengaturan sistem" />
            <PageShell wide>
                <PageHeader
                    eyebrow="Sistem"
                    title="Pengaturan sistem"
                    description="Kebijakan absensi, parameter payroll, dan izin peran. Perubahan tercatat di audit log dan berlaku pada permintaan berikutnya."
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard label="Pengguna" value={stats.users} icon={ShieldCheck} hint={`${stats.active_users} aktif`} />
                    <StatCard label="Peran" value={roles.length} icon={LockKeyhole} tone="info" hint="Termasuk super admin" />
                    <StatCard
                        label="Zona waktu"
                        value={company?.timezone.split('/').pop() ?? '—'}
                        icon={Globe2}
                        tone="success"
                        hint={company?.timezone ?? 'Belum diatur'}
                    />
                </div>

                <form onSubmit={saveCompany} className="space-y-6">
                    <SectionCard title="Perusahaan" description="Nama, alamat, dan zona waktu dasar perhitungan absensi.">
                        <div className="grid gap-5 md:grid-cols-2">
                            <Field label="Nama perusahaan" htmlFor="company-name" required error={companyForm.errors.company_name}>
                                <TextInput
                                    id="company-name"
                                    value={companyForm.data.company_name}
                                    onChange={(event) => companyForm.setData('company_name', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field
                                label="Zona waktu"
                                htmlFor="company-timezone"
                                required
                                error={companyForm.errors.timezone}
                                hint="Semua tampilan jam mengikuti zona ini."
                            >
                                <NativeSelect
                                    id="company-timezone"
                                    value={companyForm.data.timezone}
                                    onChange={(event) => companyForm.setData('timezone', event.target.value)}
                                >
                                    {timezones.map((zone) => (
                                        <option key={zone} value={zone}>
                                            {zone}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field label="Alamat" htmlFor="company-address" error={companyForm.errors.company_address} className="md:col-span-2">
                                <div className="space-y-2">
                                    <div className="flex flex-col gap-2 sm:flex-row">
                                        <TextInput
                                            id="company-address"
                                            className="min-w-0 flex-1"
                                            value={companyForm.data.company_address}
                                            onChange={(event) => companyForm.setData('company_address', event.target.value)}
                                            placeholder="Nama jalan, gedung, kota, atau gunakan posisi GPS"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={isBusy}
                                            onClick={useCurrentPosition}
                                            className="min-h-11 shrink-0 gap-1.5"
                                        >
                                            <MapPin className="size-4" />
                                            {isBusy ? 'Memproses...' : 'Gunakan posisi saat ini'}
                                        </Button>
                                    </div>
                                    <p className="text-muted-foreground text-[11px]">
                                        Alamat diisi dari GPS perangkat via OpenStreetMap / Nominatim. Periksa kembali sebelum menyimpan. Peramban
                                        akan meminta izin akses lokasi.
                                    </p>
                                    {message && (
                                        <InlineAlert tone={/gagal|ditolak|tidak|memerlukan|sibuk/i.test(message) ? 'danger' : 'info'}>
                                            {message}
                                        </InlineAlert>
                                    )}
                                </div>
                            </Field>
                        </div>
                    </SectionCard>

                    <div className="grid items-start gap-6 xl:grid-cols-2">
                        {Object.entries(GROUP_META).map(([group, meta]) => {
                            const fields = settingGroup(group);
                            if (fields.length === 0) return null;
                            const Icon = meta.icon;
                            return (
                                <SectionCard key={group} title={meta.title} description={meta.description}>
                                    <div className="text-muted-foreground mb-4 flex items-center gap-2 text-[11px]">
                                        <Icon className="size-3.5" aria-hidden /> {fields.length} parameter
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {fields.map((field) => (
                                            <Field key={field.key} label={field.label} hint={field.hint} htmlFor={`setting-${field.key}`}>
                                                <TextInput
                                                    id={`setting-${field.key}`}
                                                    type={field.type}
                                                    value={String(settingValues[field.key] ?? '')}
                                                    onChange={(event) =>
                                                        setSettingValues((current) => ({ ...current, [field.key]: event.target.value }))
                                                    }
                                                />
                                            </Field>
                                        ))}
                                    </div>
                                </SectionCard>
                            );
                        })}
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Button className="min-h-11" type="submit" disabled={savingSettings}>
                            <Save /> {savingSettings ? 'Menyimpan...' : 'Simpan pengaturan'}
                        </Button>
                        <p className="text-muted-foreground text-[11px]">Nilai kosong akan dikembalikan ke bawaan sistem.</p>
                    </div>
                </form>

                <form onSubmit={savePayroll}>
                    <SectionCard title="Parameter payroll" description="Dipakai saat payroll dihitung. Hitung ulang draf agar perubahan berlaku.">
                        <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-4">
                            <Field label="Jam kerja per hari" htmlFor="payroll-hours" required error={payrollForm.errors.hours_per_day}>
                                <TextInput
                                    id="payroll-hours"
                                    type="number"
                                    min={1}
                                    max={24}
                                    value={payrollForm.data.hours_per_day}
                                    onChange={(event) => payrollForm.setData('hours_per_day', event.target.value)}
                                />
                            </Field>
                            <Field label="Faktor telat" htmlFor="payroll-late" required error={payrollForm.errors.late_factor}>
                                <TextInput
                                    id="payroll-late"
                                    type="number"
                                    step="0.1"
                                    min={0}
                                    max={10}
                                    value={payrollForm.data.late_factor}
                                    onChange={(event) => payrollForm.setData('late_factor', event.target.value)}
                                />
                            </Field>
                            <Field
                                label="Faktor lembur hari kerja"
                                htmlFor="payroll-ot-weekday"
                                required
                                error={payrollForm.errors.overtime_weekday_factor}
                            >
                                <TextInput
                                    id="payroll-ot-weekday"
                                    type="number"
                                    step="0.1"
                                    min={0}
                                    max={10}
                                    value={payrollForm.data.overtime_weekday_factor}
                                    onChange={(event) => payrollForm.setData('overtime_weekday_factor', event.target.value)}
                                />
                            </Field>
                            <Field
                                label="Faktor lembur hari libur"
                                htmlFor="payroll-ot-holiday"
                                required
                                error={payrollForm.errors.overtime_holiday_factor}
                            >
                                <TextInput
                                    id="payroll-ot-holiday"
                                    type="number"
                                    step="0.1"
                                    min={0}
                                    max={10}
                                    value={payrollForm.data.overtime_holiday_factor}
                                    onChange={(event) => payrollForm.setData('overtime_holiday_factor', event.target.value)}
                                />
                            </Field>
                            <Field
                                label="Faktor lembur hari istirahat"
                                htmlFor="payroll-ot-off"
                                required
                                error={payrollForm.errors.overtime_day_off_factor}
                            >
                                <TextInput
                                    id="payroll-ot-off"
                                    type="number"
                                    step="0.1"
                                    min={0}
                                    max={10}
                                    value={payrollForm.data.overtime_day_off_factor}
                                    onChange={(event) => payrollForm.setData('overtime_day_off_factor', event.target.value)}
                                />
                            </Field>
                            <Field label="Pembulatan (rupiah)" htmlFor="payroll-rounding" required error={payrollForm.errors.rounding}>
                                <TextInput
                                    id="payroll-rounding"
                                    type="number"
                                    min={0}
                                    value={payrollForm.data.rounding}
                                    onChange={(event) => payrollForm.setData('rounding', event.target.value)}
                                />
                            </Field>
                            <Field label="Tunjangan hadir" htmlFor="payroll-allowance" required error={payrollForm.errors.attendance_allowance}>
                                <TextInput
                                    id="payroll-allowance"
                                    type="number"
                                    min={0}
                                    value={payrollForm.data.attendance_allowance}
                                    onChange={(event) => payrollForm.setData('attendance_allowance', event.target.value)}
                                />
                            </Field>
                            <Field
                                label="Ambang telat (menit)"
                                htmlFor="payroll-threshold"
                                hint="Dipakai untuk kelayakan tunjangan kehadiran, bukan toleransi absen. Toleransi absen diatur di Kebijakan absensi."
                                required
                                error={payrollForm.errors.late_threshold_minutes}
                            >
                                <TextInput
                                    id="payroll-threshold"
                                    type="number"
                                    min={0}
                                    max={240}
                                    value={payrollForm.data.late_threshold_minutes}
                                    onChange={(event) => payrollForm.setData('late_threshold_minutes', event.target.value)}
                                />
                            </Field>
                        </div>
                        <div className="mt-5 flex flex-wrap items-center gap-3 border-t pt-4">
                            <Button type="submit" disabled={payrollForm.processing}>
                                <Wallet /> {payrollForm.processing ? 'Menyimpan...' : 'Simpan parameter payroll'}
                            </Button>
                        </div>
                    </SectionCard>
                </form>

                <SectionCard
                    title="Peran & izin"
                    description="Izin diperiksa di server pada setiap permintaan. Super admin selalu memiliki semua izin."
                >
                    {!canManageRoles && <InlineAlert tone="info">Hanya super admin yang dapat mengubah izin peran.</InlineAlert>}
                    <div className="mt-4 space-y-4">
                        {roles.map((role) => {
                            const selected = rolePermissions[role.id] ?? [];
                            return (
                                <details key={role.id} className="surface-flat group">
                                    <summary className="flex cursor-pointer flex-wrap items-center justify-between gap-2 px-4 py-3">
                                        <div className="flex items-center gap-2">
                                            <p className="text-[13px] font-semibold tracking-wide uppercase">{role.name}</p>
                                            <StatusBadge tone="neutral">{role.users_count} pengguna</StatusBadge>
                                            {role.locked && <StatusBadge tone="primary">Terkunci</StatusBadge>}
                                        </div>
                                        <span className="text-muted-foreground text-[11px]">{selected.length} izin</span>
                                    </summary>
                                    <div className="border-t px-4 py-4">
                                        {role.locked ? (
                                            <InlineAlert tone="info">Super admin memiliki seluruh izin dan tidak dapat diubah.</InlineAlert>
                                        ) : (
                                            <>
                                                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                                    {permissionGroups.map((group) => {
                                                        const allSelected = group.items.every((item) => selected.includes(item.name));
                                                        return (
                                                            <div key={group.group} className="rounded-xl border p-3">
                                                                <div className="mb-2 flex items-center justify-between gap-2">
                                                                    <p className="text-muted-foreground text-[10px] font-semibold tracking-wide uppercase">
                                                                        {group.group}
                                                                    </p>
                                                                    {canManageRoles && (
                                                                        <button
                                                                            type="button"
                                                                            className="text-[10px] font-medium underline"
                                                                            onClick={() => toggleGroup(role.id, group, !allSelected)}
                                                                        >
                                                                            {allSelected ? 'Kosongkan' : 'Pilih semua'}
                                                                        </button>
                                                                    )}
                                                                </div>
                                                                <div className="space-y-1">
                                                                    {group.items.map((item) => (
                                                                        <label key={item.name} className="flex items-start gap-2 text-[11px]">
                                                                            <input
                                                                                type="checkbox"
                                                                                className="accent-primary mt-0.5 size-3.5"
                                                                                checked={selected.includes(item.name)}
                                                                                disabled={!canManageRoles}
                                                                                onChange={() => togglePermission(role.id, item.name)}
                                                                            />
                                                                            <span>
                                                                                <span className="block font-medium">{item.label}</span>
                                                                                <span className="mono text-muted-foreground text-[9px]">
                                                                                    {item.name}
                                                                                </span>
                                                                            </span>
                                                                        </label>
                                                                    ))}
                                                                </div>
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                                {canManageRoles && (
                                                    <div className="mt-4 flex flex-wrap items-center gap-3">
                                                        <Button size="sm" onClick={() => saveRole(role)} disabled={savingRole === role.id}>
                                                            <Save /> {savingRole === role.id ? 'Menyimpan...' : 'Simpan izin'}
                                                        </Button>
                                                        <p className="text-muted-foreground text-[11px]">
                                                            {selected.length} izin dipilih · berlaku pada permintaan berikutnya
                                                        </p>
                                                    </div>
                                                )}
                                            </>
                                        )}
                                    </div>
                                </details>
                            );
                        })}
                    </div>
                </SectionCard>
            </PageShell>
        </AppLayout>
    );
}
