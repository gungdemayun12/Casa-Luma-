export interface Option {
    id: number;
    name: string;
}
export interface Employee {
    id: number;
    name: string;
    employee_code: string;
    email: string;
    phone: string | null;
    join_date: string | null;
    status: string;
    department: Option | null;
    position: Option | null;
    work_location: Option | null;
    manager: Option | null;
    bank_name?: string | null;
    bank_account_number?: string | null;
    role?: string;
    user_active?: boolean;
    user?: { id: number; email: string; is_active: boolean; last_login_at?: string | null } | null;
}
export interface Options {
    departments: Option[];
    positions: Option[];
    locations: Option[];
    managers: Option[];
}
export interface EmployeeFormAbilities {
    assignRole: boolean;
    manageAccount: boolean;
    managePayrollFields: boolean;
}
