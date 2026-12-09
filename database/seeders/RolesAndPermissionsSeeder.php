<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        'dashboard.view',
        'employee.view.any', 'employee.view.team', 'employee.view.self', 'employee.manage',
        'org.view', 'org.manage',
        'shift.view', 'shift.manage',
        'schedule.view', 'schedule.manage', 'schedule.publish',
        'attendance.view.any', 'attendance.view.team', 'attendance.view.self', 'attendance.review',
        'correction.request', 'correction.view', 'correction.approve',
        'leave.request', 'leave.view', 'leave.approve',
        'overtime.request', 'overtime.view', 'overtime.approve',
        'shift_swap.request', 'shift_swap.view', 'shift_swap.approve',
        'device.view', 'device.view.any', 'device.revoke', 'selfie.view',
        'report.view', 'report.export', 'report.payroll',
        'payroll.view', 'payslip.view.self', 'payroll.manage', 'payroll.approve', 'payroll.export',
        'period.lock', 'period.unlock',
        'settings.manage', 'role.manage', 'audit.view',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $matrix = $this->matrix();

        foreach ($matrix as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Explicit per-role matrix.
     *
     * The HR row used to be "every permission minus a few", which silently
     * handed HR `settings.manage`, `audit.view` and `device.view`. That made the
     * sidebar offer screens the server rejects. Each row is now written out so
     * seeded permissions and the sidebar cannot disagree.
     *
     * `device.view.any` is the company-wide device register (HR, super admin,
     * auditor). Roles that only manage their own handsets keep `device.view`
     * and never see another employee's device.
     *
     * @return array<string, array<int, string>>
     */
    public function matrix(): array
    {
        return [
            'super_admin' => array_values(array_diff(self::PERMISSIONS, [
                'correction.request', 'leave.request', 'overtime.request', 'shift_swap.request',
                // Tanpa profil karyawan, izin swalayan ini tidak mungkin dipakai.
                'employee.view.self', 'attendance.view.self', 'payslip.view.self',
            ])),
            'hr_admin' => [
                'dashboard.view',
                // Direktori seluruh perusahaan; HR tidak punya profil karyawan sendiri.
                'employee.view.any', 'employee.manage',
                'org.view', 'org.manage',
                'shift.view', 'shift.manage',
                'schedule.view', 'schedule.manage', 'schedule.publish',
                'attendance.view.any', 'attendance.review',
                'correction.view', 'correction.approve',
                'leave.view', 'leave.approve',
                'overtime.view', 'overtime.approve',
                'shift_swap.view', 'shift_swap.approve',
                'device.view', 'device.view.any', 'device.revoke', 'selfie.view',
                'report.view', 'report.export', 'report.payroll',
                'payroll.view', 'payroll.manage', 'payroll.export',
                'period.lock',
            ],
            'manager' => [
                'dashboard.view',
                'employee.view.team', 'employee.view.self',
                'org.view',
                'shift.view',
                'schedule.view', 'schedule.manage',
                'attendance.view.team', 'attendance.view.self', 'attendance.review',
                'correction.request', 'correction.view', 'correction.approve',
                'leave.request', 'leave.view', 'leave.approve',
                'overtime.request', 'overtime.view', 'overtime.approve',
                'shift_swap.request', 'shift_swap.view', 'shift_swap.approve',
                'device.view', 'selfie.view',
                'report.view',
                'payslip.view.self',
            ],
            'employee' => [
                'dashboard.view',
                'employee.view.self',
                'shift.view',
                'schedule.view',
                'attendance.view.self',
                'correction.request', 'correction.view',
                'leave.request', 'leave.view',
                'overtime.request', 'overtime.view',
                'shift_swap.request', 'shift_swap.view',
                'device.view', 'selfie.view',
                'payslip.view.self',
            ],
            'auditor' => [
                'dashboard.view',
                'employee.view.any', 'employee.view.team',
                'org.view',
                'shift.view', 'schedule.view',
                'attendance.view.any', 'attendance.view.team',
                'correction.view', 'leave.view', 'overtime.view', 'shift_swap.view',
                'report.view', 'report.payroll',
                'payroll.view',
                'audit.view',
            ],
        ];
    }
}
