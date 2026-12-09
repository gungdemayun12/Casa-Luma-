<?php

namespace Tests\Feature;

use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\PeriodLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class CorrectionTimeTest extends TestCase
{
    use CreatesHadirWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
        $this->travelTo($this->companyAt('2026-03-12', '10:00:00'));
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'work_date' => '2026-03-10', 'type' => 'wrong_time',
            'requested_in_at' => '08:00', 'requested_out_at' => '17:00',
            'reason' => 'Mesin absensi tidak berfungsi.', 'attachment' => null,
        ], $overrides);
    }

    private function night(): void
    {
        $this->shift->update(['start_time' => '22:00:00', 'end_time' => '06:00:00', 'crosses_midnight' => true]);
        $this->makeSchedule($this->employee, '2026-03-10');
    }

    public function test_browser_times_use_historical_work_date_and_company_timezone_and_approval_recalculates_that_day(): void
    {
        $this->makeSchedule($this->employee, '2026-03-10');
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload())->assertSessionHasNoErrors();
        $correction = AttendanceCorrection::sole();
        $this->assertSame('2026-03-10 00:00:00', $correction->requested_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-10 09:00:00', $correction->requested_out_at->format('Y-m-d H:i:s'));
        $this->actingAsVerified($this->hrUser)->post('/corrections/'.$correction->id.'/approve')->assertSessionHasNoErrors();
        $day = AttendanceDay::sole();
        $this->assertSame('2026-03-10', $day->work_date->toDateString());
        $this->assertSame(480, $day->worked_minutes);
        $this->assertSame('2026-03-10 00:00:00', $day->first_in_at->format('Y-m-d H:i:s'));
    }

    public function test_overnight_both_clocks_roll_checkout_to_next_day(): void
    {
        $this->night();
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['requested_in_at' => '22:00', 'requested_out_at' => '06:00']))->assertSessionHasNoErrors();
        $correction = AttendanceCorrection::sole();
        $this->assertSame('2026-03-10 14:00:00', $correction->requested_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-10 22:00:00', $correction->requested_out_at->format('Y-m-d H:i:s'));
        $this->actingAsVerified($this->hrUser)->post('/corrections/'.$correction->id.'/approve')->assertSessionHasNoErrors();
        $this->assertSame(420, AttendanceDay::sole()->worked_minutes);
    }

    public function test_missing_out_uses_night_schedule_even_without_existing_entry(): void
    {
        $this->night();
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['type' => 'missing_out', 'requested_in_at' => '', 'requested_out_at' => '06:00']))->assertSessionHasNoErrors();
        $this->assertSame('2026-03-10 22:00:00', AttendanceCorrection::sole()->requested_out_at->format('Y-m-d H:i:s'));
    }

    public function test_missing_out_uses_existing_entry(): void
    {
        $this->night();
        AttendanceDay::query()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-03-10', 'status' => 'present', 'first_in_at' => '2026-03-10 14:00:00']);
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['type' => 'missing_out', 'requested_in_at' => '', 'requested_out_at' => '06:00']))->assertSessionHasNoErrors();
        $this->assertSame('2026-03-10 22:00:00', AttendanceCorrection::sole()->requested_out_at->format('Y-m-d H:i:s'));
    }

    public function test_approval_pairs_one_sided_correction_with_existing_utc_punch(): void
    {
        $this->night();
        AttendancePunch::query()->create([
            'employee_id' => $this->employee->id, 'work_date' => '2026-03-10',
            'type' => 'in', 'punched_at' => '2026-03-10 14:00:00',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        app(RecalculateAttendanceDay::class)->execute($this->employee, '2026-03-10');
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['type' => 'missing_out', 'requested_in_at' => '', 'requested_out_at' => '06:00']))->assertSessionHasNoErrors();
        $this->actingAsVerified($this->hrUser)->post('/corrections/'.AttendanceCorrection::sole()->id.'/approve')->assertSessionHasNoErrors();
        $this->assertSame(420, AttendanceDay::sole()->worked_minutes);
        $this->assertSame('2026-03-10', AttendanceDay::sole()->work_date->toDateString());
    }

    public function test_missing_in_keeps_work_date_when_existing_out_is_next_day(): void
    {
        $this->night();
        AttendanceDay::query()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-03-10', 'status' => 'present', 'last_out_at' => '2026-03-10 22:00:00']);
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['type' => 'missing_in', 'requested_in_at' => '22:00', 'requested_out_at' => '']))->assertSessionHasNoErrors();
        $this->assertSame('2026-03-10 14:00:00', AttendanceCorrection::sole()->requested_in_at->format('Y-m-d H:i:s'));
    }

    public function test_invalid_clock_and_relative_or_date_only_inputs_are_rejected(): void
    {
        foreach (['25:00', '08:70', 'tomorrow', '2026-03-10', '2026-02-30T08:00:00', ['08:00']] as $value) {
            $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['requested_in_at' => $value]))->assertSessionHasErrors('requested_in_at');
        }
        $this->assertDatabaseCount('attendance_corrections', 0);
    }

    public function test_unscheduled_reverse_and_equal_times_are_not_assumed_to_be_overnight(): void
    {
        foreach (['06:00', '22:00'] as $out) {
            $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['requested_in_at' => '22:00', 'requested_out_at' => $out]))->assertSessionHasErrors('requested_out_at');
        }
        $this->assertDatabaseCount('attendance_corrections', 0);
    }

    public function test_one_sided_correction_cannot_reverse_existing_pair(): void
    {
        AttendanceDay::query()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-03-10', 'status' => 'present', 'last_out_at' => '2026-03-10 09:00:00']);
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['type' => 'missing_in', 'requested_in_at' => '18:00', 'requested_out_at' => '']))->assertSessionHasErrors('requested_in_at');
    }

    public function test_explicit_datetimes_keep_dates_and_offsets_including_unscheduled_overnight(): void
    {
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['requested_in_at' => '2026-03-10T22:00:00+08:00', 'requested_out_at' => '2026-03-11T06:00:00+08:00']))->assertSessionHasNoErrors();
        $this->assertSame('2026-03-10 22:00:00', AttendanceCorrection::sole()->requested_out_at->format('Y-m-d H:i:s'));
    }

    public function test_explicit_reverse_datetimes_and_equal_overnight_clocks_are_rejected(): void
    {
        $this->night();
        foreach ([
            ['requested_in_at' => '22:00', 'requested_out_at' => '22:00'],
            ['requested_in_at' => '2026-03-10T22:00:00+08:00', 'requested_out_at' => '2026-03-10T06:00:00+08:00'],
        ] as $times) {
            $this->actingAs($this->employeeUser)->post('/corrections', $this->payload($times))->assertSessionHasErrors('requested_out_at');
        }
        $this->assertDatabaseCount('attendance_corrections', 0);
    }

    public function test_day_shift_does_not_roll_reverse_times_and_missing_modes_require_their_clock(): void
    {
        $this->makeSchedule($this->employee, '2026-03-10');
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['requested_out_at' => '07:00']))->assertSessionHasErrors('requested_out_at');
        foreach (['in', 'out'] as $side) {
            $this->post('/corrections', $this->payload(['type' => 'missing_'.$side, 'requested_'.$side.'_at' => '']))->assertSessionHasErrors('requested_'.$side.'_at');
        }
    }

    public function test_location_only_correction_does_not_require_clock_inputs(): void
    {
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['type' => 'wrong_location', 'requested_in_at' => '', 'requested_out_at' => '']))->assertSessionHasNoErrors();
        $this->assertNull(AttendanceCorrection::sole()->requested_in_at);
    }

    public function test_period_lock_and_request_window_still_reject_browser_payload(): void
    {
        $this->actingAs($this->employeeUser)->post('/corrections', $this->payload(['work_date' => '2026-02-01']))->assertSessionHasErrors('work_date');
        PeriodLock::query()->create(['company_id' => $this->company->id, 'period' => '2026-03', 'status' => 'locked']);
        $this->post('/corrections', $this->payload())->assertSessionHasErrors('work_date');
        $this->assertDatabaseCount('attendance_corrections', 0);
    }
}
