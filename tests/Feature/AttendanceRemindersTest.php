<?php

namespace Tests\Feature;

use App\Support\Notify\WorkflowNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class AttendanceRemindersTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
        Mail::fake();
    }

    public function test_reminder_is_due_thirty_minutes_before_company_local_start_and_is_durable(): void
    {
        $this->makeSchedule($this->employee, '2026-03-10');
        $this->travelTo(CarbonImmutable::parse('2026-03-09 23:29:00', 'UTC'));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);

        $this->travelTo(CarbonImmutable::parse('2026-03-09 23:30:00', 'UTC'));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-03-09 23:45:00', 'UTC'));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('attendance_reminder_deliveries', 1);
        $this->assertDatabaseHas('attendance_reminder_deliveries', ['shift_starts_at' => '2026-03-10 00:00:00']);
    }

    public function test_midnight_boundary_uses_company_timezone_not_application_timezone(): void
    {
        config(['app.timezone' => 'UTC']);
        $this->company->update(['timezone' => 'Asia/Jakarta']);
        $this->shift->update(['start_time' => '00:15:00']);
        $this->makeSchedule($this->employee, '2026-03-11');
        $this->travelTo(CarbonImmutable::parse('2026-03-10 16:45:00', 'UTC'));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_drafts_inactive_users_and_started_shifts_are_not_reminded(): void
    {
        $this->makeSchedule($this->employee, '2026-03-10', status: 'draft');
        $this->makeSchedule($this->teammate, '2026-03-10');
        $this->teammate->user->update(['is_active' => false]);
        $this->makeSchedule($this->outsider, '2026-03-09');
        $this->travelTo($this->companyAt('2026-03-10', '07:30:00'));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
        $this->makeSchedule($this->outsider, '2026-03-10');
        $this->travelTo($this->companyAt('2026-03-10', '08:00:00'));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->assertDatabaseCount('attendance_reminder_deliveries', 0);
    }

    public function test_delayed_tick_catches_up_and_changed_start_gets_a_new_reminder(): void
    {
        $this->makeSchedule($this->employee, '2026-03-10');
        $this->travelTo($this->companyAt('2026-03-10', '07:35:00'));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->shift->update(['start_time' => '09:00:00']);
        $this->travelTo($this->companyAt('2026-03-10', '08:30:00'));
        $this->artisan('attendance:reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('attendance_reminder_deliveries', 2);
    }

    public function test_failed_notification_does_not_leave_a_delivery_receipt(): void
    {
        $this->makeSchedule($this->employee, '2026-03-10');
        $this->travelTo($this->companyAt('2026-03-10', '07:30:00'));
        $this->mock(WorkflowNotifier::class)->shouldReceive('employee')->once()
            ->andThrow(new \RuntimeException('Delivery failed'));

        try {
            $this->artisan('attendance:reminders')->run();
            $this->fail('Expected delivery failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Delivery failed', $exception->getMessage());
        }

        $this->assertDatabaseCount('attendance_reminder_deliveries', 0);
    }
}
