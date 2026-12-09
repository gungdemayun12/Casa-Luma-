import { canOpenNavItem, roleLabel } from '@/components/hadir/access';
import { navigationGroups } from '@/components/hadir/navigation';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import AppLayout from '@/layouts/app-layout';
import { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, LockKeyhole, ShieldCheck, XCircle } from 'lucide-react';

interface MatrixRow {
    role: string;
    permissions: string[];
}

const GROUP_LABELS: Record<string, string> = {
    'employee.view': 'Karyawan',
    'org.': 'Organisasi',
    shift: 'Shift',
    schedule: 'Jadwal',
    attendance: 'Absensi',
    correction: 'Koreksi',
    leave: 'Cuti',
    overtime: 'Lembur',
    shift_swap: 'Tukar shift',
    device: 'Perangkat',
    selfie: 'Selfie',
    report: 'Laporan',
    payroll: 'Payroll',
    payslip: 'Slip',
    period: 'Periode',
    settings: 'Pengaturan',
    role: 'Role',
    audit: 'Audit',
    dashboard: 'Ringkasan',
};

function groupOf(permission: string): string {
    const entry = Object.keys(GROUP_LABELS).find((prefix) => permission.startsWith(prefix));
    return entry ? GROUP_LABELS[entry] : 'Lainnya';
}

export default function AccessMatrix({ roles }: { roles: MatrixRow[] }) {
    const { auth } = usePage<SharedData>().props;
    const currentRole = auth.user.role;

    // The same rule the sidebar uses, so this preview never promises a dead link.
    const hasEmployeeProfile = Boolean(auth.user.employee);
    const canOpen = (permission?: string | string[]) => {
        if (!permission) return true;
        const list = Array.isArray(permission) ? permission : [permission];
        return list.some((entry) => auth.user.permissions.includes(entry));
    };
    const canOpenItem = (item: (typeof navigationGroups)[number]['items'][number]) => canOpenNavItem(item, canOpen, hasEmployeeProfile);

    const permissionGroups = Array.from(new Set(roles.flatMap((role) => role.permissions))).reduce<Record<string, string[]>>((groups, permission) => {
        const label = groupOf(permission);
        groups[label] = [...(groups[label] ?? []), permission];
        return groups;
    }, {});

    return (
        <AppLayout breadcrumbs={[{ title: 'Hak akses', href: '/settings/access' }]}>
            <Head title="Hak akses role" />
            <PageShell>
                <PageHeader
                    eyebrow="Tata kelola akses"
                    title="Hak akses per role"
                    description="Ringkasan kewenangan tiap role dan menu yang tampil untuk role Anda saat ini."
                    actions={
                        <Link href="/settings/system" className="text-primary inline-flex min-h-11 items-center text-sm underline">
                            Kelola role
                        </Link>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard label="Role aktif" value={roles.length} icon={ShieldCheck} tone="info" hint="Termasuk super admin" />
                    <StatCard label="Role Anda" value={roleLabel(currentRole)} icon={LockKeyhole} hint="Sesi saat ini" />
                    <StatCard label="Wewenang Anda" value={auth.user.permissions.length} icon={CheckCircle2} tone="success" hint="Permission aktif" />
                </div>

                <SectionCard title="Kewenangan tiap role" description="Centang berarti role memegang izin tersebut." bleed>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[720px] text-left text-[12px]">
                            <thead className="bg-muted/40">
                                <tr>
                                    <th className="px-4 py-3 font-semibold">Izin</th>
                                    {roles.map((role) => (
                                        <th key={role.role} className="px-4 py-3 text-center font-semibold whitespace-nowrap">
                                            {roleLabel(role.role)}
                                            {role.role === currentRole && <span className="text-primary block text-[10px] font-normal">Anda</span>}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {Object.entries(permissionGroups).map(([group, permissions]) => (
                                    <>
                                        <tr key={`group-${group}`} className="bg-muted/20">
                                            <td colSpan={roles.length + 1} className="px-4 py-2 text-[11px] font-semibold tracking-wide uppercase">
                                                {group}
                                            </td>
                                        </tr>
                                        {permissions.map((permission) => (
                                            <tr key={permission}>
                                                <td className="mono px-4 py-2">{permission}</td>
                                                {roles.map((role) => {
                                                    const allowed = role.permissions.includes(permission);
                                                    return (
                                                        <td key={`${role.role}-${permission}`} className="px-4 py-2 text-center">
                                                            {allowed ? (
                                                                <CheckCircle2 className="text-success mx-auto size-4" aria-label="Diizinkan" />
                                                            ) : (
                                                                <XCircle
                                                                    className="text-muted-foreground/40 mx-auto size-4"
                                                                    aria-label="Tidak diizinkan"
                                                                />
                                                            )}
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        ))}
                                    </>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </SectionCard>

                <SectionCard
                    title="Menu yang tampil untuk Anda"
                    description="Menu mengikuti izin dan profil karyawan; server tetap memeriksa setiap permintaan."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        {navigationGroups
                            .map((group) => ({ ...group, items: group.items.filter(canOpenItem) }))
                            .filter((group) => group.items.length > 0)
                            .map((group) => (
                                <div key={group.title}>
                                    <p className="text-muted-foreground mb-1 text-[10px] font-semibold tracking-[0.15em] uppercase">{group.title}</p>
                                    <ul className="space-y-1 text-sm">
                                        {group.items.map((item) => (
                                            <li key={item.url}>{item.title}</li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                    </div>
                </SectionCard>
            </PageShell>
        </AppLayout>
    );
}
