<?php

namespace Tests\Feature\Security;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Device;
use App\Models\Employee;
use App\Models\User;
use App\Policies\AttendanceDayPolicy;
use App\Policies\EmployeePolicy;
use App\Support\Access\DataScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class CompanyDataScopeTest extends TestCase
{
    use CreatesHadirWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public function test_company_readers_are_scoped_even_without_employee_profiles(): void
    {
        $foreign = $this->foreignEmployee();
        foreach ([$this->hrUser, $this->superAdminUser, $this->auditorUser] as $user) {
            $this->assertContains($this->employee->id, DataScope::employeeIds($user));
            $this->assertNotContains($foreign->id, DataScope::employeeIds($user));
            $this->assertFalse(DataScope::canSeeEmployee($user, $foreign));
            $this->assertFalse(Employee::visibleTo($user)->whereKey($foreign->id)->exists());
        }
    }

    public function test_foreign_direct_report_cannot_bypass_company_boundary(): void
    {
        $foreign = $this->foreignEmployee();
        $foreign->update(['manager_id' => $this->manager->id]);
        $this->assertFalse(DataScope::canSeeEmployee($this->managerUser, $foreign));
        $this->assertNotContains($foreign->id, DataScope::employeeIds($this->managerUser));
        $this->assertTrue(DataScope::canSeeEmployee($this->managerUser, $this->teammate));
    }

    public function test_missing_company_and_empty_company_fail_closed(): void
    {
        $user = User::factory()->create();
        $user->assignRole('hr_admin');
        $this->assertSame([0], DataScope::employeeIds($user));
        $this->assertFalse(Employee::visibleTo($user)->exists());
        $user->update(['company_id' => Company::create(['name' => 'Empty', 'timezone' => 'Asia/Makassar'])->id]);
        $this->assertSame([0], DataScope::employeeIds($user));
        $this->assertFalse(Employee::visibleTo($user)->exists());
    }

    public function test_employee_writes_and_attendance_reads_reject_foreign_objects(): void
    {
        $foreign = $this->foreignEmployee();
        $policy = new EmployeePolicy;
        foreach (['view', 'update', 'delete', 'invite', 'viewSalary'] as $ability) {
            $this->assertFalse($policy->$ability($this->hrUser, $foreign));
        }
        $day = AttendanceDay::create(['employee_id' => $foreign->id, 'work_date' => '2026-03-02', 'status' => 'present', 'trust_level' => 'verified']);
        $this->assertFalse((new AttendanceDayPolicy)->view($this->hrUser, $day));
        $this->assertFalse((new AttendanceDayPolicy)->viewEmployeeDate($this->hrUser, $foreign->id));
        $this->assertFalse(DataScope::apply(AttendanceDay::query(), $this->hrUser)->exists());
        $this->actingAsVerified($this->hrUser)->delete("/employees/{$foreign->id}")->assertForbidden();
        $this->assertSame('active', $foreign->fresh()->status);
    }

    /**
     * Karyawan dan manajer memegang `device.view` agar bisa mengelola perangkat
     * sendiri. Daftar perangkat tidak boleh memperlihatkan perangkat rekan kerja.
     */
    public function test_self_service_roles_only_see_their_own_devices(): void
    {
        $app = fn (Employee $employee, string $name) => Device::create([
            'employee_id' => $employee->id,
            'name' => $name,
            'platform' => 'pwa',
            'token_hash' => hash('sha256', $name),
        ]);

        $app($this->employee, 'HP Karyawan');
        $app($this->teammate, 'HP Rekan');
        $app($this->manager, 'HP Manajer');

        $this->actingAsVerified($this->employeeUser)->get('/devices')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('devices.data', 1)
                ->where('devices.data.0.name', 'HP Karyawan'));

        // Manajer memegang `device.view` tanpa `employee.view.team`, sehingga hanya
        // perangkatnya sendiri yang boleh tampil — bukan perangkat seluruh tim.
        $this->actingAsVerified($this->managerUser)->get('/devices')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('devices.data', 1)
                ->where('devices.data.0.name', 'HP Manajer'));
    }

    public function test_device_list_and_revocation_do_not_cross_company_boundary(): void
    {
        $foreign = $this->foreignEmployee();
        $device = Device::create([
            'employee_id' => $foreign->id, 'name' => 'Foreign device',
            'platform' => 'pwa', 'token_hash' => hash('sha256', 'foreign-device'),
        ]);
        $this->actingAsVerified($this->hrUser)->get('/devices')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('devices.data', 0));
        $this->actingAsVerified($this->hrUser)->post("/devices/{$device->id}/revoke")->assertNotFound();
        $this->assertNull($device->fresh()->revoked_at);
    }

    private function foreignEmployee(): Employee
    {
        $company = Company::create(['name' => 'Foreign fixture', 'timezone' => 'Asia/Makassar']);

        return Employee::create(['company_id' => $company->id, 'employee_code' => 'FOREIGN', 'name' => 'Foreign employee', 'email' => 'foreign@example.test', 'join_date' => '2024-01-01', 'status' => 'active']);
    }
}
