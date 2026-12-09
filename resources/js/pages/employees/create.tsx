import { PageHeader, PageShell } from '@/components/hadir/page-header';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import EmployeeForm from './employee-form';
import { Options } from './types';

export default function Create({ options, suggestedCode }: { options: Options; suggestedCode: string }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Karyawan', href: '/employees' },
                { title: 'Tambah karyawan', href: '/employees/create' },
            ]}
        >
            <Head title="Tambah karyawan" />
            <PageShell>
                <PageHeader title="Tambah karyawan" description="Buat akun dan tentukan penempatan kerja." />
                <EmployeeForm options={options} suggestedCode={suggestedCode} />
            </PageShell>
        </AppLayout>
    );
}
