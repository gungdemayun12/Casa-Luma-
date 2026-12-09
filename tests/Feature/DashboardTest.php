<?php

namespace Tests\Feature;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\LocationProofToken;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\Time\CompanyTime;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        // Every real account holds a role; the dashboard is permission-gated.
        $this->actingAsVerified($this->employeeUser);

        $this->get('/dashboard')->assertOk();
    }

    public function test_user_without_dashboard_permission_is_denied()
    {
        $this->actingAsVerified(User::factory()->create());

        $this->get('/dashboard')->assertForbidden();
    }

    public function test_auditor_gets_read_only_company_dashboard()
    {
        $this->actingAsVerified($this->auditorUser);

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('dashboard')
                ->where('viewer', 'auditor')
                ->where('employeeToday', null)
                ->where('trendDays', 30));
    }

    public function test_manager_dashboard_counts_published_team_schedules_without_counting_drafts_or_other_teams()
    {
        $date = CompanyTime::today()->toDateString();

        $this->makeSchedule($this->employee, $date);
        $teammateSchedule = $this->makeSchedule($this->teammate, $date);
        $this->makeSchedule($this->outsider, $date);
        $this->makeSchedule($this->manager, $date, status: 'draft');

        AttendanceDay::query()->create([
            'employee_id' => $this->teammate->id,
            'schedule_id' => $teammateSchedule->id,
            'work_date' => $date,
            'status' => 'present',
        ]);

        $this->actingAs($this->managerUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('viewer', 'manager')
                ->where('stats.scheduled', 2)
                ->where('stats.not_yet', 1)
                ->where('trendDays', 7)
                ->has('trend', 7)
                ->where('shiftCoverage.0.scheduled', 2)
                ->where('shiftCoverage.0.attending', 1)
                ->where('shiftCoverage.0.gap', 1));
    }

    public function test_hr_dashboard_reports_readiness_and_location_counts_for_its_company()
    {
        $date = CompanyTime::today()->toDateString();
        $period = CompanyTime::today()->format('Y-m');

        AttendanceDay::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => $date,
            'status' => 'present',
            'flags' => ['missing_out'],
        ]);
        $offScheduleDay = AttendanceDay::query()->create([
            'employee_id' => $this->teammate->id,
            'work_date' => CompanyTime::today()->subDay()->toDateString(),
            'status' => 'off_schedule',
            'trust_level' => 'blocked',
            'flags' => ['off_schedule'],
        ]);
        AttendanceCorrection::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => $date,
            'type' => 'missing_out',
            'reason' => 'Punch keluar belum tercatat',
        ]);

        $leaveType = LeaveType::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Cuti tahunan',
        ]);
        LeaveRequest::query()->create([
            'employee_id' => $this->employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => $date,
            'end_date' => $date,
            'reason' => 'Keperluan keluarga',
        ]);

        $location = WorkLocation::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Lokasi tanpa koordinat',
            'radius_m' => 150,
            'mode' => 'gps_only',
            'is_active' => true,
        ]);
        LocationProofToken::query()->create([
            'work_location_id' => $location->id,
            'token_hash' => str_repeat('a', 64),
            'signature' => 'signature',
            'expires_at' => now('UTC')->subMinutes(5),
        ]);
        PayrollRun::query()->create([
            'company_id' => $this->company->id,
            'period' => $period,
            'status' => 'pending',
            'total_gross' => 0,
            'total_deductions' => 0,
            'total_net' => 0,
        ]);

        $this->actingAsVerified($this->hrUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('viewer', 'hr')
                ->where('trendDays', 30)
                ->has('trend', 30)
                ->where('trend.29.present', 1)
                ->where('periodReadiness.incomplete_punches', 1)
                ->where('periodReadiness.pending_corrections', 1)
                ->where('periodReadiness.pending_leaves', 1)
                ->where('periodReadiness.locked', false)
                ->where('locationStatus.active', 2)
                ->where('locationStatus.without_coordinates', 1)
                ->where('locationStatus.expired_qr_tokens', 1)
                ->has('exceptions', 2)
                ->where('payrollReadiness.pending_runs', 1));

        $this->post('/attendance/'.$offScheduleDay->id.'/review', [
            'action' => 'verify',
            'note' => 'Kasus telah ditinjau',
        ])->assertRedirect();

        $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('exceptions', 1));
    }

    public function test_super_admin_dashboard_reports_aggregate_system_health_without_device_identity()
    {
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'available_at' => time(),
            'created_at' => time(),
        ]);

        foreach (range(1, 3) as $index) {
            Device::query()->create([
                'employee_id' => $this->employee->id,
                'name' => 'Perangkat uji '.$index,
                'platform' => 'web',
                'token_hash' => hash('sha256', 'device-'.$index),
            ]);
        }
        Device::query()->create([
            'employee_id' => $this->employee->id,
            'platform' => 'web',
            'token_hash' => hash('sha256', 'revoked-device'),
            'revoked_at' => now('UTC')->subHour(),
        ]);

        $this->actingAsVerified($this->superAdminUser);
        AuditLog::record('payroll.exported', null, [], ['count' => 1]);

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('viewer', 'super_admin')
                ->where('systemHealth.pending_jobs', 1)
                ->where('systemHealth.failed_jobs', 0)
                ->where('systemHealth.device_anomalies.revoked_last_24h', 1)
                ->where('systemHealth.device_anomalies.employees_with_three_or_more_active_devices', 1)
                ->where('systemHealth.recent_audit.0.action', 'payroll.exported')
                ->where('systemHealth.recent_audit.0.actor', null));
    }

    public function test_employee_dashboard_shows_week_summary_and_only_a_released_payslip()
    {
        Carbon::setTestNow(CompanyTime::today()->startOfWeek(Carbon::MONDAY)->addDays(2)->setTime(12, 0));
        $date = CompanyTime::today()->toDateString();
        $this->makeSchedule($this->employee, $date, status: 'draft');
        AttendanceDay::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => $date,
            'status' => 'late',
            'late_minutes' => 12,
            'overtime_minutes' => 45,
        ]);
        AttendanceDay::query()->create([
            'employee_id' => $this->employee->id,
            'work_date' => CompanyTime::today()->startOfWeek(Carbon::MONDAY)->toDateString(),
            'status' => 'on_leave',
        ]);

        $run = PayrollRun::query()->create([
            'company_id' => $this->company->id,
            'period' => CompanyTime::today()->format('Y-m'),
            'status' => 'approved',
            'created_by' => $this->hrUser->id,
            'approved_by' => $this->superAdminUser->id,
            'approved_at' => now('UTC'),
            'total_gross' => 100000,
            'total_deductions' => 0,
            'total_net' => 100000,
        ]);
        PayrollItem::query()->create([
            'payroll_run_id' => $run->id,
            'employee_id' => $this->employee->id,
            'gross' => 100000,
            'deductions' => 0,
            'net' => 100000,
        ]);
        $draftRun = PayrollRun::query()->create([
            'company_id' => $this->company->id,
            'period' => CompanyTime::today()->addMonthNoOverflow()->format('Y-m'),
            'status' => 'draft',
            'total_gross' => 0,
            'total_deductions' => 0,
            'total_net' => 0,
        ]);
        PayrollItem::query()->create([
            'payroll_run_id' => $draftRun->id,
            'employee_id' => $this->employee->id,
            'gross' => 0,
            'deductions' => 0,
            'net' => 0,
        ]);

        $this->actingAs($this->employeeUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('viewer', 'employee')
                ->where('weekSummary.present', 1)
                ->where('weekSummary.late', 1)
                ->where('weekSummary.leave', 1)
                ->where('weekSummary.overtime_minutes', 45)
                ->where('employeeToday.schedule', null)
                ->where('latestPayslip.period', $run->period)
                ->where('latestPayslip.url', route('payroll.payslip', [$run->id, $this->employee->id])));
    }
}
