import { LucideIcon } from 'lucide-react';

export interface EmployeeRef {
    id: number;
    employee_code?: string;
    name: string;
    department?: { id: number; name: string } | null;
    position?: { id: number; name: string } | null;
    work_location?: { id: number; name: string } | null;
    manager?: { id: number; name: string } | null;
    status?: string;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    email_verified_at: string | null;
    mfa_confirmed_at: string | null;
    avatar?: string;
    roles: string[];
    role: string;
    permissions: string[];
    employee: {
        id: number;
        employee_code: string;
        name: string;
        department_id: number | null;
        position_id: number | null;
        work_location_id: number | null;
        manager_id: number | null;
        status: string;
    } | null;
    employee_detail: {
        department: { id: number; name: string } | null;
        position: { id: number; name: string } | null;
        work_location: { id: number; name: string } | null;
    } | null;
    created_at?: string;
    updated_at?: string;
    [key: string]: unknown;
}

/** Alias kept for the starter-kit components that expect a `User`. */
export type User = AuthUser;

export interface Auth {
    user: AuthUser;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Show the item when the user has any of these permissions. */
    permission?: string | string[];
    badge?: number;
    exact?: boolean;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginator<T> {
    data: T[];
    current_page: number;
    first_page_url: string;
    from: number | null;
    last_page: number;
    last_page_url: string;
    links: PaginationLink[];
    next_page_url: string | null;
    path: string;
    per_page: number;
    prev_page_url: string | null;
    to: number | null;
    total: number;
}

export interface NotificationItem {
    id: string;
    title: string;
    message: string;
    url: string | null;
    kind?: string;
    read_at?: string | null;
    created_at: string | null;
}

export interface FlashData {
    success?: string | null;
    error?: string | null;
    recovery_codes?: string[] | null;
}

export interface CompanyInfo {
    id: number;
    name: string;
    timezone: string;
}

export interface SharedData {
    name: string;
    company: CompanyInfo | null;
    timezone: string;
    serverTime: string;
    auth: Auth;
    can: Record<string, boolean>;
    flash: FlashData;
    notifications: NotificationItem[];
    unreadNotifications: number;
    [key: string]: unknown;
}
