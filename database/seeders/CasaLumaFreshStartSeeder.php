<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PayrollSetting;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/** Explicit operational reset; never invoked by DatabaseSeeder. */
class CasaLumaFreshStartSeeder extends Seeder
{
    public function run(): void
    {
        $directory = getenv('CASA_LUMA_VERIFIED_BACKUP');
        $manifest = $directory ? json_decode(file_get_contents($directory.'/manifest.json'), true) : null;
        if (! $manifest || ! ($manifest['verified_restore'] ?? false)
            || $manifest['database'] !== DB::connection()->getDatabaseName()
            || ! hash_equals($manifest['sha256'], hash_file('sha256', $directory.'/hadir.sql'))) {
            throw new RuntimeException('A verified complete backup is required.');
        }
        if (getenv('CASA_LUMA_CONFIRM_RESET') !== 'DELETE_OLD_OPERATIONAL_DATA') {
            throw new RuntimeException('Explicit reset confirmation is required.');
        }
        $admins = User::query()->where('is_super_admin', true)->get();
        if (! $admins->contains('is_active', true) || Company::count() !== 1) {
            throw new RuntimeException('Expected one company and an active super administrator.');
        }
        $credentialPath = $directory.'/new-employee-credentials.csv';
        $credentials = fopen($credentialPath, 'x');
        if (! $credentials) {
            throw new RuntimeException('Cannot create private credential file; use a new backup for every reset.');
        }
        fputcsv($credentials, ['employee_code', 'name', 'email', 'password']);
        try {
            DB::transaction(function () use ($admins, $credentials) {
                foreach (['attendance_reminder_deliveries', 'attendance_adjustments', 'attendance_corrections',
                    'attendance_punches', 'attendance_days', 'shift_swaps', 'leave_requests', 'overtime_requests',
                    'payroll_item_lines', 'payroll_items', 'payroll_runs', 'period_locks', 'schedules',
                    'employee_salaries', 'devices', 'data_consents', 'location_proof_tokens', 'notifications',
                    'notification_preferences', 'audit_logs', 'holidays', 'jobs', 'job_batches', 'failed_jobs',
                    'password_reset_tokens', 'sessions', 'cache', 'cache_locks'] as $table) {
                    DB::table($table)->delete();
                }
                DB::table('employees')->update(['manager_id' => null]);
                DB::table('employees')->delete();
                foreach (['model_has_roles', 'model_has_permissions'] as $table) {
                    DB::table($table)->whereNotIn('model_id', $admins->modelKeys())->delete();
                }
                DB::table('users')->whereNotIn('id', $admins->modelKeys())->delete();
                $company = Company::firstOrFail();
                $company->update(['name' => 'Casa Luma', 'address' => null, 'logo_path' => null, 'timezone' => 'Asia/Makassar']);
                $location = WorkLocation::orderBy('id')->firstOrFail();
                WorkLocation::where('id', '!=', $location->id)->delete();
                // Preserve the existing main-office geofence, pending the owner's confirmation.
                $location->update(['name' => 'Casa Luma Office', 'address' => null, 'wifi_ssid' => null, 'wifi_bssid' => null]);
                Shift::query()->delete();
                Shift::create(['company_id' => $company->id, 'name' => 'Casa Luma 09:00–17:00',
                    'start_time' => '09:00:00', 'end_time' => '17:00:00', 'crosses_midnight' => false,
                    'break_minutes' => 0, 'late_tolerance_minutes' => 10, 'early_leave_tolerance_minutes' => 5,
                    'overtime_tolerance_minutes' => 0, 'color' => '#2563eb', 'is_active' => true]);
                Setting::set('company_timezone', 'Asia/Makassar', 'attendance');
                Setting::set('payroll_hours_per_day', 8, 'payroll');
                PayrollSetting::query()->update(['hours_per_day' => 8]);
                $names = [
                    'I Wayan Adi Pranata', 'Ni Made Ayu Purnami', 'I Nyoman Agus Wirawan', 'Ni Ketut Sri Utami',
                    'I Putu Gede Mahendra', 'Ni Kadek Dwi Lestari', 'I Komang Dika Saputra', 'Ni Luh Putu Sari',
                    'I Wayan Dharma Putra', 'Ni Made Ratna Dewi', 'I Nyoman Surya Wibawa', 'Ni Ketut Desi Paramita',
                    'I Putu Bayu Santika', 'Ni Kadek Rina Wulandari', 'I Komang Ari Setiawan', 'Ni Luh Made Puspita',
                    'I Wayan Yoga Pradnyana', 'Ni Made Diah Kusumawati', 'I Nyoman Budi Artawan', 'Ni Ketut Lina Maharani',
                    'I Putu Eka Sudarsana', 'Ni Kadek Intan Pratiwi', 'I Komang Yudi Permana', 'Ni Luh Ketut Widyasari',
                    'I Wayan Oka Suardana', 'Ni Made Candra Kirani', 'I Nyoman Wahyu Adnyana', 'Ni Ketut Mira Anggreni',
                    'I Putu Angga Wijaya', 'Ni Kadek Trisna Yanti',
                ];
                $codes = ['OPS', 'FIN', 'HRD', 'TEC', 'SLS'];
                foreach ($names as $index => $name) {
                    $department = Department::where('code', $codes[intdiv($index, 6)])->firstOrFail();
                    $position = Position::where('department_id', $department->id)->orderBy('id')->firstOrFail();
                    $code = 'CL-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
                    $email = strtolower($code).'@casaluma.test';
                    $password = bin2hex(random_bytes(16));
                    $user = User::create(['company_id' => $company->id, 'name' => $name, 'email' => $email,
                        'password' => Hash::make($password), 'email_verified_at' => now('UTC'), 'is_active' => true]);
                    $user->assignRole('employee');
                    Employee::create(['company_id' => $company->id, 'user_id' => $user->id,
                        'department_id' => $department->id, 'position_id' => $position->id,
                        'work_location_id' => $location->id, 'employee_code' => $code,
                        'name' => $name, 'email' => $email, 'join_date' => now('Asia/Makassar')->toDateString(), 'status' => 'active']);
                    if (fputcsv($credentials, [$code, $name, $email, $password]) === false) {
                        throw new RuntimeException('Credential write failed.');
                    }
                }
                if (Employee::count() !== 30 || WorkLocation::count() !== 1 || Shift::count() !== 1) {
                    throw new RuntimeException('Reset validation failed.');
                }
                foreach ($admins as $admin) {
                    if (User::findOrFail($admin->id)->getRawOriginal('password') !== $admin->getRawOriginal('password')) {
                        throw new RuntimeException('Administrator credential preservation failed.');
                    }
                }
            });
        } finally {
            fclose($credentials);
        }
    }
}
