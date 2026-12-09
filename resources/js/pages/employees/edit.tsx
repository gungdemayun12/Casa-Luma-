import { PageHeader, PageShell } from '@/components/hadir/page-header';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import EmployeeForm from './employee-form';
import { Employee, EmployeeFormAbilities, Options } from './types';

export default function Edit({
    employee,
    options,
    can,
}: {
    employee: Employee;
    options: Options;
    can?: EmployeeFormAbilities;
}) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Karyawan', href: '/employees' },
                { title: employee.name, href: `/employees/${employee.id}` },
                { title: 'Ubah', href: `/employees/${employee.id}/edit` },
            ]}
        >
            <Head title={`Ubah ${employee.name}`} />
            <PageShell>
                <PageHeader title="Ubah data karyawan" description={`${employee.employee_code} · ${employee.name}`} />
                <EmployeeForm employee={employee} options={options} can={can} />
            </PageShell>
        </AppLayout>
    );
}
