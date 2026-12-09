import { EmptyState } from '@/components/hadir/empty-state';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { Paginator } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Employee, Option } from './types';

export default function Index({
    employees,
    filters,
    departments,
    canManage,
}: {
    employees: Paginator<Employee>;
    filters: { search: string; department: string | null; status: string };
    departments: Option[];
    canManage: boolean;
}) {
    const form = useForm({ search: filters.search, department: filters.department ?? '', status: filters.status });
    return (
        <AppLayout breadcrumbs={[{ title: 'Karyawan', href: '/employees' }]}>
            <Head title="Karyawan" />
            <PageShell>
                <PageHeader
                    title="Karyawan"
                    description="Penempatan, atasan, dan status akses karyawan."
                    actions={
                        canManage && (
                            <Button className="min-h-11" asChild>
                                <Link href="/employees/create">Tambah karyawan</Link>
                            </Button>
                        )
                    }
                />
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.get('/employees', { preserveState: true });
                    }}
                    className="flex flex-wrap items-end gap-3"
                    aria-busy={form.processing}
                >
                    <div className="min-w-48 flex-1 space-y-2">
                        <Label htmlFor="search">Nama, kode, atau email</Label>
                        <Input
                            id="search"
                            className="min-h-11"
                            value={form.data.search}
                            onChange={(event) => form.setData('search', event.target.value)}
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="department">Departemen</Label>
                        <select
                            id="department"
                            className="bg-background min-h-11 rounded-md border px-3 text-sm"
                            value={form.data.department}
                            onChange={(event) => form.setData('department', event.target.value)}
                        >
                            <option value="">Semua departemen</option>
                            {departments.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="status">Status</Label>
                        <select
                            id="status"
                            className="bg-background min-h-11 rounded-md border px-3 text-sm"
                            value={form.data.status}
                            onChange={(event) => form.setData('status', event.target.value)}
                        >
                            <option value="all">Semua status</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </select>
                    </div>
                    <Button className="min-h-11" disabled={form.processing}>
                        {form.processing ? 'Memuat...' : 'Terapkan'}
                    </Button>
                    <Button className="min-h-11" variant="ghost" asChild>
                        <Link href="/employees">Atur ulang</Link>
                    </Button>
                </form>
                <SectionCard title={`${employees.total.toLocaleString('id-ID')} karyawan`} bleed>
                    {employees.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                title="Tidak ada karyawan yang cocok"
                                description="Ubah pencarian atau filter. Jika data belum tersedia, tambahkan karyawan terlebih dahulu."
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {employees.data.map((employee) => (
                                <Link
                                    key={employee.id}
                                    href={`/employees/${employee.id}`}
                                    className="hover:bg-muted/50 focus-visible:ring-ring grid gap-3 p-5 transition-colors focus-visible:ring-2 md:grid-cols-[2fr_1fr_1fr_auto] md:items-center"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium break-words">{employee.name}</p>
                                        <p className="text-muted-foreground text-sm">{employee.employee_code}</p>
                                    </div>
                                    <div className="text-sm">
                                        <p>{employee.department?.name ?? 'Departemen belum ditetapkan'}</p>
                                        <p className="text-muted-foreground">{employee.position?.name ?? 'Jabatan belum ditetapkan'}</p>
                                    </div>
                                    <p className="text-muted-foreground text-sm">{employee.work_location?.name ?? 'Lokasi belum ditetapkan'}</p>
                                    <div>
                                        <StatusBadge tone={employee.status === 'active' ? 'success' : 'neutral'}>
                                            {employee.status === 'active'
                                                ? 'Aktif'
                                                : employee.status === 'resigned'
                                                  ? 'Mengundurkan diri'
                                                  : 'Nonaktif'}
                                        </StatusBadge>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}
                    <nav className="flex flex-wrap items-center justify-between gap-3 border-t p-4" aria-label="Halaman karyawan">
                        <p className="text-muted-foreground text-sm">
                            Halaman {employees.current_page} dari {employees.last_page}
                        </p>
                        <div className="flex gap-2">
                            {employees.prev_page_url && (
                                <Button className="min-h-11" variant="outline" asChild>
                                    <Link href={employees.prev_page_url}>Sebelumnya</Link>
                                </Button>
                            )}
                            {employees.next_page_url && (
                                <Button className="min-h-11" variant="outline" asChild>
                                    <Link href={employees.next_page_url}>Berikutnya</Link>
                                </Button>
                            )}
                        </div>
                    </nav>
                </SectionCard>
            </PageShell>
        </AppLayout>
    );
}
