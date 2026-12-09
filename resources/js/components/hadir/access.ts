import { NavGroup, NavItem } from '@/types';

/**
 * Shared navigation metadata for the sidebar and mobile tabs.
 * Server authorization remains the single source of truth.
 */

export interface RoleProfile {
    /** Human label shown in the header and access matrix. */
    label: string;
    /** Concise description of the dashboard scope for this role. */
    dashboardTitle: string;
    dashboardDescription: string;
}

export const ROLE_PROFILES: Record<string, RoleProfile> = {
    super_admin: {
        label: 'Super admin',
        dashboardTitle: 'Kesehatan sistem',
        dashboardDescription: 'Pantau kehadiran seluruh perusahaan, antrean, perangkat, dan jejak audit.',
    },
    hr_admin: {
        label: 'HR admin',
        dashboardTitle: 'Operasional HR',
        dashboardDescription: 'Kesiapan periode, lokasi kerja, pengajuan tim, dan persiapan payroll.',
    },
    manager: {
        label: 'Manajer',
        dashboardTitle: 'Kehadiran tim',
        dashboardDescription: 'Kehadiran bawahan langsung, cakupan shift, dan persetujuan pengajuan tim.',
    },
    employee: {
        label: 'Karyawan',
        dashboardTitle: 'Kehadiran saya',
        dashboardDescription: 'Shift hari ini, catatan kehadiran, pengajuan, dan slip gaji Anda.',
    },
    auditor: {
        label: 'Auditor',
        dashboardTitle: 'Kehadiran perusahaan',
        dashboardDescription: 'Tinjau kehadiran dan pengajuan secara read-only; perubahan data tidak tersedia.',
    },
};

export function roleProfile(role: string | null | undefined): RoleProfile {
    return (
        ROLE_PROFILES[role ?? ''] ?? {
            label: role ? role.replaceAll('_', ' ') : 'Pengguna',
            dashboardTitle: 'Ringkasan kehadiran',
            dashboardDescription: 'Ringkasan kehadiran sesuai kewenangan akun Anda.',
        }
    );
}

export function roleLabel(role: string | null | undefined): string {
    return roleProfile(role).label;
}

export function filterNavigation(groups: NavGroup[], can: (permission?: string | string[]) => boolean): NavGroup[] {
    return groups
        .map((group) => ({ ...group, items: group.items.filter((item) => can(item.permission)) }))
        .filter((group) => group.items.length > 0);
}

/** Mobile self-service needs both the permission and a linked employee profile. */
export function canUseMobileMode(can: Record<string, boolean>, hasEmployeeProfile: boolean): boolean {
    return hasEmployeeProfile && Boolean(can['attendance.view.self']);
}

/**
 * Menus backed by a personal employee record. Holding `attendance.view.self`
 * is not enough: an account without a linked employee profile would open a 403
 * page, so the menu must stay hidden.
 */
const EMPLOYEE_PROFILE_ROUTES = ['/attendance/mine'];

/**
 * Can the signed-in account actually open the destination of this menu?
 *
 * Combines the permission check with the extra data requirements that the
 * server enforces, so the sidebar never offers a dead link.
 */
export function canOpenNavItem(
    item: NavItem,
    can: (permission?: string | string[]) => boolean,
    hasEmployeeProfile: boolean,
): boolean {
    if (!can(item.permission)) return false;
    if (EMPLOYEE_PROFILE_ROUTES.includes(item.url) && !hasEmployeeProfile) return false;
    return true;
}
