import { NavGroup } from '@/types';
import {
    Activity,
    AlarmClock,
    BarChart3,
    Bell,
    Building2,
    CalendarDays,
    ClipboardCheck,
    Clock3,
    Fingerprint,
    Gauge,
    KeyRound,
    LayoutDashboard,
    LayoutGrid,
    MapPin,
    MonitorSmartphone,
    ReceiptText,
    Repeat2,
    Settings2,
    ShieldCheck,
    UserCog,
    Users,
} from 'lucide-react';

/**
 * Single source of truth for the desktop sidebar and mobile navigation.
 *
 * `permission` mirrors the backend authorization for the destination route.
 * Hiding an item is presentation only; the server remains authoritative.
 */

const employeeDirectoryPermissions = ['employee.view.any', 'employee.view.team'];

/** Attendance registers are review boards: self-service users only get "Absensi saya". */
const attendanceBoardPermissions = ['attendance.view.any', 'attendance.view.team'];

/** A personal attendance history needs both the permission and an employee profile. */
export const selfAttendancePermissions = ['attendance.view.self'];

/** Approvers see the request queues; requesters only see their own submissions. */
export const approvalQueuePermissions = {
    correction: ['correction.approve'],
    leave: ['leave.approve'],
    overtime: ['overtime.approve'],
    shift_swap: ['shift_swap.approve'],
} as const;

/** Payroll screens: administration/preparation or read-only auditing. */
const payrollPermissions = ['payroll.view', 'payroll.manage'];

export const navigationGroups: NavGroup[] = [
    {
        title: 'Ringkasan',
        items: [
            { title: 'Ringkasan', url: '/dashboard', icon: LayoutDashboard, permission: 'dashboard.view', exact: true },
            { title: 'Absensi saya', url: '/attendance/mine', icon: Fingerprint, permission: selfAttendancePermissions, exact: true },
        ],
    },
    {
        title: 'Kehadiran',
        items: [
            { title: 'Rekap absensi', url: '/attendance', icon: Clock3, permission: attendanceBoardPermissions, exact: true },
            { title: 'Papan kehadiran', url: '/attendance/board', icon: LayoutGrid, permission: attendanceBoardPermissions, exact: true },
            { title: 'Jadwal kerja', url: '/schedules', icon: CalendarDays, permission: 'schedule.view' },
            { title: 'Laporan', url: '/reports', icon: BarChart3, permission: 'report.view' },
        ],
    },
    {
        title: 'Organisasi',
        items: [
            { title: 'Data karyawan', url: '/employees', icon: Users, permission: employeeDirectoryPermissions },
            { title: 'Struktur organisasi', url: '/organization', icon: Building2, permission: 'org.view' },
            { title: 'Lokasi kerja', url: '/locations', icon: MapPin, permission: 'org.view' },
            { title: 'Shift kerja', url: '/shifts', icon: AlarmClock, permission: 'shift.view' },
        ],
    },
    {
        title: 'Pengajuan',
        items: [
            { title: 'Koreksi absensi', url: '/corrections', icon: ClipboardCheck, permission: 'correction.view' },
            { title: 'Cuti', url: '/leave', icon: CalendarDays, permission: 'leave.view' },
            { title: 'Lembur', url: '/overtime', icon: Activity, permission: 'overtime.view' },
            { title: 'Tukar shift', url: '/shift-swaps', icon: Repeat2, permission: 'shift_swap.view' },
        ],
    },
    {
        title: 'Payroll',
        items: [{ title: 'Payroll & slip', url: '/payroll', icon: ReceiptText, permission: payrollPermissions }],
    },
    {
        title: 'Sistem',
        items: [
            { title: 'Notifikasi', url: '/notifications', icon: Bell, exact: true },
            { title: 'Perangkat', url: '/devices', icon: MonitorSmartphone, permission: 'device.view' },
            { title: 'Jejak audit', url: '/audit', icon: ShieldCheck, permission: 'audit.view' },
            { title: 'Pengaturan sistem', url: '/settings/system', icon: Settings2, permission: 'settings.manage' },
            { title: 'Hak akses', url: '/settings/access', icon: ShieldCheck, permission: 'role.manage', exact: true },
        ],
    },
    {
        title: 'Akun',
        items: [
            { title: 'Profil & keamanan', url: '/settings/profile', icon: UserCog, exact: true },
            { title: 'Kata sandi', url: '/settings/password', icon: KeyRound, exact: true },
            { title: 'Tampilan', url: '/settings/appearance', icon: Gauge, exact: true },
        ],
    },
];

export function isNavItemActive(url: string, current: string, exact?: boolean): boolean {
    const path = current.split('?')[0];
    if (path === url) return true;
    if (exact) return false;
    return path.startsWith(url.endsWith('/') ? url : `${url}/`);
}

/**
 * Label yang jujur terhadap cakupan data.
 *
 * Judul menu yang sama bisa berarti cakupan berbeda: HR melihat seluruh
 * perusahaan, manajer hanya bawahan langsung. Label disesuaikan agar tidak
 * menimbulkan kesan akses yang lebih luas daripada yang sebenarnya.
 */
export function navItemTitle(
    item: { url: string; title: string },
    isCompanyWide: boolean,
): string {
    if (isCompanyWide) return item.title;

    const scoped: Record<string, string> = {
        '/employees': 'Data tim',
        '/attendance': 'Absensi tim',
        '/attendance/board': 'Papan tim',
    };

    return scoped[item.url] ?? item.title;
}
