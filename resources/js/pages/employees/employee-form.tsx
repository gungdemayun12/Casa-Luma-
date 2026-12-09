import { SectionCard } from '@/components/hadir/section-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { Employee, EmployeeFormAbilities, Options } from './types';

export default function EmployeeForm({
    employee,
    options,
    suggestedCode = '',
    can = { assignRole: true, manageAccount: true, managePayrollFields: true },
}: {
    employee?: Employee;
    options: Options;
    suggestedCode?: string;
    can?: EmployeeFormAbilities;
}) {
    const form = useForm({
        name: employee?.name ?? '',
        email: employee?.email ?? '',
        employee_code: employee?.employee_code ?? suggestedCode,
        phone: employee?.phone ?? '',
        join_date: employee?.join_date ?? '',
        department_id: String(employee?.department?.id ?? ''),
        position_id: String(employee?.position?.id ?? ''),
        work_location_id: String(employee?.work_location?.id ?? ''),
        manager_id: String(employee?.manager?.id ?? ''),
        role: employee?.role ?? 'employee',
        status: employee?.status ?? 'active',
        bank_name: employee?.bank_name ?? '',
        bank_account_number: employee?.bank_account_number ?? '',
        user_active: employee?.user_active ?? true,
    });
    const fields = [
        ['name', 'Nama lengkap', 'text'],
        ['email', 'Email', 'email'],
        ['employee_code', 'Kode karyawan', 'text'],
        ['phone', 'Nomor telepon', 'tel'],
        ['join_date', 'Tanggal bergabung', 'date'],
        ['bank_name', 'Nama bank', 'text'],
        ['bank_account_number', 'Nomor rekening', 'text'],
    ] as const;
    const selects = [
        ['department_id', 'Departemen', options.departments],
        ['position_id', 'Jabatan', options.positions],
        ['work_location_id', 'Lokasi kerja', options.locations],
        ['manager_id', 'Atasan langsung', options.managers],
    ] as const;
    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                if (employee) form.put(`/employees/${employee.id}`);
                else form.post('/employees');
            }}
            className="space-y-6"
        >
            <SectionCard title="Identitas dan penempatan" description="Data ini digunakan untuk jadwal, cakupan tim, dan rekap kehadiran.">
                <div className="grid gap-5 md:grid-cols-2">
                    {fields.map(([key, label, type]) => (
                        <div className="space-y-2" key={key}>
                            <Label htmlFor={key}>{label}</Label>
                            <Input
                                className="min-h-11"
                                id={key}
                                type={type}
                                value={form.data[key]}
                                required={['name', 'email', 'employee_code', 'join_date'].includes(key)}
                                onChange={(event) => form.setData(key, event.target.value)}
                            />
                            <InputError message={form.errors[key]} />
                        </div>
                    ))}
                    {selects.map(([key, label, values]) => (
                        <div className="space-y-2" key={key}>
                            <Label htmlFor={key}>{label}</Label>
                            <select
                                id={key}
                                className="bg-background focus-visible:ring-ring min-h-11 w-full rounded-md border px-3 text-sm focus-visible:ring-2"
                                value={form.data[key]}
                                onChange={(event) => form.setData(key, event.target.value)}
                            >
                                <option value="">Belum ditetapkan</option>
                                {values.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors[key]} />
                        </div>
                    ))}
                    <div className="space-y-2">
                        <Label htmlFor="role">Peran akun</Label>
                        <select
                            id="role"
                            className="bg-background min-h-11 w-full rounded-md border px-3 text-sm"
                            value={form.data.role}
                            disabled={!can.assignRole && !!employee}
                            onChange={(event) => form.setData('role', event.target.value)}
                        >
                            {employee ? (
                                <>
                                    <option value="employee">Karyawan</option>
                                    <option value="manager">Manajer</option>
                                </>
                            ) : (
                                <option value="employee">Karyawan</option>
                            )}
                        </select>
                        <InputError message={form.errors.role} />
                        {!can.assignRole && (
                            <p className="text-muted-foreground text-xs">
                                Peran akun hanya dapat diubah oleh pengelola peran.
                            </p>
                        )}
                    </div>
                    {employee && (
                        <>
                            <div className="space-y-2">
                                <Label htmlFor="status">Status karyawan</Label>
                                <select
                                    id="status"
                                    className="bg-background min-h-11 w-full rounded-md border px-3 text-sm"
                                    value={form.data.status}
                                    onChange={(event) => form.setData('status', event.target.value)}
                                >
                                    <option value="active">Aktif</option>
                                    <option value="inactive">Nonaktif</option>
                                    <option value="resigned">Mengundurkan diri</option>
                                </select>
                                <InputError message={form.errors.status} />
                            </div>
                            <label className="flex min-h-11 items-center gap-3">
                                <input
                                    type="checkbox"
                                    checked={form.data.user_active}
                                    onChange={(event) => form.setData('user_active', event.target.checked)}
                                />
                                Izinkan akun masuk
                            </label>
                        </>
                    )}
                </div>
            </SectionCard>
            {!employee && (
                <p className="text-muted-foreground text-sm">
                    Kata sandi sementara akan ditampilkan setelah karyawan dibuat. Sampaikan melalui saluran pribadi dan minta karyawan menggantinya.
                </p>
            )}
            <div className="flex flex-wrap gap-3">
                <Button className="min-h-11" disabled={form.processing} type="submit">
                    {form.processing ? 'Menyimpan...' : 'Simpan karyawan'}
                </Button>
                <Button className="min-h-11" variant="outline" asChild>
                    <Link href={employee ? `/employees/${employee.id}` : '/employees'}>Batal</Link>
                </Button>
            </div>
        </form>
    );
}
