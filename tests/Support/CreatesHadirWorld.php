<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Builds a small but realistic company for feature tests without running the
 * slow demo seeder. Every helper creates real rows so policies, scopes and
 * relationships are exercised exactly as in production.
 */
trait CreatesHadirWorld
{
    protected Company $company;

    protected WorkLocation $location;

    protected Shift $shift;

    protected Department $department;

    protected User $superAdminUser;

    protected User $hrUser;

    protected User $managerUser;

    protected User $employeeUser;

    protected User $auditorUser;

    protected Employee $manager;

    protected Employee $employee;

    protected Employee $teammate;

    protected Employee $outsider;

    protected function setUpHadirWorld(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);

        $this->company = Company::query()->create([
            'name' => 'PT Uji Hadir',
            'address' => 'Jalan Pengujian 1',
            'timezone' => 'Asia/Makassar',
        ]);

        $this->location = WorkLocation::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Kantor Pusat',
            'address' => 'Jalan Pengujian 1',
            'latitude' => -5.1476650,
            'longitude' => 119.4327320,
            'radius_m' => 150,
            'mode' => 'gps_only',
            'is_active' => true,
        ]);

        $this->department = Department::query()->create([
            'company_id' => $this->company->id,
            'code' => 'TEC',
            'name' => 'Teknologi',
        ]);

        $this->shift = Shift::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Pagi',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'crosses_midnight' => false,
            'break_minutes' => 60,
            'late_tolerance_minutes' => 10,
            'early_leave_tolerance_minutes' => 5,
            'overtime_tolerance_minutes' => 0,
            'color' => '#2563eb',
            'is_active' => true,
        ]);

        [$this->managerUser, $this->manager] = $this->makeEmployee('MGR-001', 'Manajer Uji', 'manager@hadir.test', 'manager');
        [$this->employeeUser, $this->employee] = $this->makeEmployee('EMP-001', 'Karyawan Uji', 'employee@hadir.test', 'employee', $this->manager->id);
        [, $this->teammate] = $this->makeEmployee('EMP-002', 'Rekan Tim', 'teammate@hadir.test', 'employee', $this->manager->id);

        // A second manager with their own report, used to prove team scopes do
        // not leak across reporting lines.
        [, $outsiderManager] = $this->makeEmployee('MGR-002', 'Manajer Lain', 'other-manager@hadir.test', 'manager');
        [, $this->outsider] = $this->makeEmployee('EMP-003', 'Karyawan Lain', 'outsider@hadir.test', 'employee', $outsiderManager->id);

        $this->superAdminUser = $this->makeUser('superadmin@hadir.test', 'super_admin', privileged: true);
        $this->hrUser = $this->makeUser('hr@hadir.test', 'hr_admin', privileged: true);
        $this->auditorUser = $this->makeUser('auditor@hadir.test', 'auditor');
    }

    /**
     * @return array{0: User, 1: Employee}
     */
    protected function makeEmployee(
        string $code,
        string $name,
        string $email,
        string $role,
        ?int $managerId = null,
    ): array {
        $user = $this->makeUser($email, $role);

        $employee = Employee::query()->create([
            'company_id' => $this->company->id,
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'work_location_id' => $this->location->id,
            'manager_id' => $managerId,
            'employee_code' => $code,
            'name' => $name,
            'email' => $email,
            'join_date' => '2024-01-01',
            'status' => 'active',
        ]);

        return [$user, $employee];
    }

    protected function makeUser(string $email, string $role, bool $privileged = false): User
    {
        $user = User::factory()->create([
            'company_id' => $this->company->id,
            'name' => str($email)->before('@')->replace('.', ' ')->title()->toString(),
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'mfa_secret' => $privileged ? 'JBSWY3DPEHPK3PXP' : null,
            'mfa_confirmed_at' => $privileged ? now('UTC') : null,
        ]);

        $user->assignRole($role);

        return $user;
    }

    /**
     * Sign in without tripping the MFA gate for privileged accounts.
     */
    protected function actingAsVerified(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'auth.password_confirmed_at' => time(),
        ]);
    }

    protected function makeSchedule(
        Employee $employee,
        string $workDate,
        ?Shift $shift = null,
        ?WorkLocation $location = null,
        string $status = 'published',
    ): Schedule {
        return Schedule::query()->create([
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'shift_id' => ($shift ?? $this->shift)->id,
            'work_location_id' => ($location ?? $this->location)->id,
            'work_date' => $workDate,
            'status' => $status,
            'published_at' => now('UTC'),
            'published_by' => $this->hrUser?->id,
        ]);
    }

    /**
     * Company-timezone Carbon instance for an exact clock time on a date.
     */
    protected function companyAt(string $date, string $time): CarbonImmutable
    {
        return CompanyTime::at($date, $time);
    }
}
