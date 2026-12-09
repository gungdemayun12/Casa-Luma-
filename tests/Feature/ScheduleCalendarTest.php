<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class ScheduleCalendarTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public function test_calendar_is_paginated_by_employee_while_stats_cover_the_whole_month(): void
    {
        $employees = Employee::query()->where('status', 'active')->get();

        for ($index = 1; $index <= 25; $index++) {
            [, $created] = $this->makeEmployee(
                sprintf('CAL-%03d', $index),
                sprintf('Karyawan Kalender %02d', $index),
                sprintf('calendar-%02d@hadir.test', $index),
                'employee',
            );
            $employees[] = $created;
        }

        $this->assertCount(30, $employees);

        foreach ($employees as $employee) {
            $this->makeSchedule($employee, '2026-03-02');
        }

        $this->actingAsVerified($this->hrUser)
            ->get('/schedules?month=2026-03&page=1')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('schedules/index')
                ->where('pagination.current_page', 1)
                ->where('pagination.last_page', 2)
                ->where('pagination.per_page', 20)
                ->where('pagination.total', 30)
                ->has('employeeRows', 20)
                ->has('schedules', 20)
                ->where('stats.total', 30)
                ->where('stats.published', 30));

        $this->actingAsVerified($this->hrUser)
            ->get('/schedules?month=2026-03&page=2')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('employeeRows', 10)
                ->has('schedules', 10)
                ->where('stats.total', 30));

        $this->actingAsVerified($this->hrUser)
            ->get('/schedules?month=2026-03&page=1')
            ->assertInertia(fn ($page) => $page
                ->where('days.0.date', '2026-03-01')
                ->where('days.0.is_weekly_off', true)
                ->where('days.1.date', '2026-03-02')
                ->where('days.1.is_weekly_off', false));
    }

    public function test_shift_filter_only_lists_employees_with_a_matching_schedule(): void
    {
        $otherShift = Shift::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Sore',
            'start_time' => '17:00:00',
            'end_time' => '23:00:00',
            'crosses_midnight' => false,
            'break_minutes' => 0,
            'late_tolerance_minutes' => 0,
            'early_leave_tolerance_minutes' => 0,
            'overtime_tolerance_minutes' => 0,
            'color' => '#f97316',
            'is_active' => true,
        ]);

        $this->makeSchedule($this->employee, '2026-03-02');
        $this->makeSchedule($this->teammate, '2026-03-02', $otherShift);

        $this->actingAsVerified($this->hrUser)
            ->get('/schedules?month=2026-03&shift='.$otherShift->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('employeeRows', 1)
                ->where('employeeRows.0.id', $this->teammate->id)
                ->where('stats.total', 1));
    }
}
