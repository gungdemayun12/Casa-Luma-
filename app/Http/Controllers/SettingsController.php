<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\PayrollSetting;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access\RoleGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'settings.manage');

        $company = Company::current();
        $settings = Setting::query()->orderBy('group')->orderBy('key')->get()
            ->groupBy('group')
            ->map(fn ($group) => $group->mapWithKeys(fn (Setting $setting) => [$setting->key => $setting->value])->all())
            ->all();

        $roles = Role::query()
            ->with('permissions:id,name')
            ->withCount('users')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->values(),
                'users_count' => $role->users_count,
                'locked' => $role->name === 'super_admin',
            ]);

        $permissionGroups = Permission::query()
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Permission $permission) => explode('.', $permission->name)[0])
            ->map(fn ($items, $group) => [
                'group' => $group,
                'items' => $items->map(fn (Permission $permission) => [
                    'name' => $permission->name,
                    'label' => str($permission->name)->replace('.', ' ')->replace('_', ' ')->title(),
                ])->values(),
            ])
            ->values();

        return Inertia::render('settings/index', [
            'company' => $company?->only(['id', 'name', 'address', 'timezone']),
            'settings' => $settings,
            'payroll' => PayrollSetting::current()->only([
                'hours_per_day', 'late_factor', 'overtime_weekday_factor',
                'overtime_holiday_factor', 'overtime_day_off_factor', 'rounding',
                'attendance_allowance', 'late_threshold_minutes',
            ]),
            'roles' => $roles,
            'permissionGroups' => $permissionGroups,
            'stats' => [
                'users' => User::query()->count(),
                'active_users' => User::query()->where('is_active', true)->count(),
                'timezones' => timezone_identifiers_list(),
            ],
            'canManageRoles' => $request->user()->can('role.manage'),
        ]);
    }

    public function accessMatrix(Request $request): Response
    {
        // Role administration is a super-admin control; the matrix is not exposed
        // to other roles even by direct URL.
        $this->authorizePermission($request, 'role.manage');

        $roles = Role::query()
            ->with('permissions:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'role' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('settings/access', ['roles' => $roles]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorizePermission($request, 'settings.manage');

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:160'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'settings' => ['nullable', 'array'],
            'settings.*' => ['nullable'],
        ]);

        $company = Company::current();
        $before = $company?->only(['name', 'address', 'timezone']);
        $company?->update([
            'name' => $data['company_name'],
            'address' => $data['company_address'] ?? null,
            'timezone' => $data['timezone'],
        ]);

        $allowed = array_keys(Setting::DEFAULTS);
        foreach ($data['settings'] ?? [] as $key => $value) {
            if (! in_array($key, $allowed, true)) {
                continue;
            }

            $default = Setting::DEFAULTS[$key];
            if (is_int($default) || is_float($default)) {
                $value = is_numeric($value) ? $value + 0 : $default;
            } elseif (is_string($default)) {
                $value = trim((string) $value);
            }

            Setting::set($key, $value, $this->groupFor($key));
        }

        AuditLog::record('settings.updated', $company, $before ?? [], [
            'name' => $data['company_name'],
            'timezone' => $data['timezone'],
            'settings' => array_keys($data['settings'] ?? []),
        ]);

        return back()->with('success', 'Pengaturan perusahaan disimpan.');
    }

    public function updatePayroll(Request $request): RedirectResponse
    {
        $this->authorizePermission($request, 'settings.manage');

        $data = $request->validate([
            'hours_per_day' => ['required', 'integer', 'min:1', 'max:24'],
            'late_factor' => ['required', 'numeric', 'min:0', 'max:10'],
            'overtime_weekday_factor' => ['required', 'numeric', 'min:0', 'max:10'],
            'overtime_holiday_factor' => ['required', 'numeric', 'min:0', 'max:10'],
            'overtime_day_off_factor' => ['required', 'numeric', 'min:0', 'max:10'],
            'rounding' => ['required', 'integer', 'min:0', 'max:100000'],
            'attendance_allowance' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'late_threshold_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ]);

        $payroll = PayrollSetting::current();
        $before = $payroll->only(array_keys($data));
        $payroll->update($data);

        foreach ([
            'payroll_hours_per_day' => $data['hours_per_day'],
            'payroll_late_factor' => $data['late_factor'],
            'payroll_overtime_weekday_factor' => $data['overtime_weekday_factor'],
            'payroll_overtime_holiday_factor' => $data['overtime_holiday_factor'],
            'payroll_overtime_day_off_factor' => $data['overtime_day_off_factor'],
            'payroll_rounding' => $data['rounding'],
            'attendance_allowance' => $data['attendance_allowance'],
            'late_threshold_minutes' => $data['late_threshold_minutes'],
        ] as $key => $value) {
            Setting::set($key, $value, 'payroll');
        }

        AuditLog::record('settings.payroll_updated', $payroll, $before, $data);

        return back()->with('success', 'Parameter payroll disimpan. Hitung ulang payroll draf agar berlaku.');
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        $this->authorizePermission($request, 'role.manage');

        if ($role->name === 'super_admin') {
            return back()->with('error', 'Peran super admin selalu memiliki semua izin dan tidak dapat diubah.');
        }

        $data = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        $before = $role->permissions->pluck('name')->all();
        $role->syncPermissions($data['permissions']);

        AuditLog::record('role.permissions_updated', $role, $before, $data['permissions']);

        return back()->with('success', 'Izin peran '.$role->name.' diperbarui. Perubahan berlaku pada permintaan berikutnya.');
    }

    private function groupFor(string $key): string
    {
        foreach ([
            'device' => ['max_devices_per_employee'],
            'privacy' => ['selfie_retention_days', 'data_consent_version'],
            'offline' => ['max_offline_punches', 'offline_queue_ttl_hours'],
            'payroll' => ['payroll_hours_per_day', 'payroll_late_factor', 'payroll_overtime_weekday_factor', 'payroll_overtime_holiday_factor', 'payroll_overtime_day_off_factor', 'payroll_rounding', 'attendance_allowance', 'late_threshold_minutes'],
        ] as $group => $keys) {
            if (in_array($key, $keys, true)) {
                return $group;
            }
        }

        return 'attendance';
    }

    private function authorizePermission(Request $request, string $permission): void
    {
        abort_unless(RoleGuard::permits($request->user(), $permission), 403);
    }
}
