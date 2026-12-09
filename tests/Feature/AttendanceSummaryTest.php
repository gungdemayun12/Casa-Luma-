<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceDay;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class AttendanceSummaryTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    public function test_summary_covers_all_filtered_days_independently_of_pagination(): void
    {
        $this->setUpHadirWorld();
        $flags = [null, [], ['missing_out'], ['off_schedule'], ['outside_geofence'], ['unregistered_device'], ['missing_out', 'off_schedule'], ['duplicate_selfie']];
        $days = collect();
        for ($i = 0; $i < 40; $i++) {
            $days->push(AttendanceDay::query()->create([
                'employee_id' => $this->employee->id,
                'work_date' => CarbonImmutable::parse('2026-01-01')->addDays($i)->toDateString(),
                'status' => $i < 30 ? 'present' : 'late',
                'trust_level' => $i % 9 === 0 ? 'review' : 'verified',
                'flags' => $flags[$i % count($flags)],
                'late_minutes' => $i,
                'overtime_minutes' => $i * 2,
                'worked_minutes' => 400 + $i,
                'reviewed_at' => $i % 3 === 0 ? now() : null,
            ]));
        }

        $this->actingAsVerified($this->hrUser);
        $filters = ['from' => '2026-01-01', 'to' => '2026-02-28'];
        foreach ([1, 2] as $page) {
            $this->assertSummary($filters + ['page' => $page], $days, $page === 1 ? 25 : 15);
        }
        $filtered = $days->filter(fn ($day) => $day->status === AttendanceStatus::Present);
        foreach ([1, 2] as $page) {
            $this->assertSummary($filters + ['status' => 'present', 'department' => $this->department->id, 'search' => 'EMP-001', 'page' => $page], $filtered, $page === 1 ? 25 : 5);
        }
        $this->assertSummary($filters + ['trust' => 'verified'], $days->filter(fn ($day) => $day->trust_level->value === 'verified'), 25);
        $this->assertSummary($filters + ['search' => 'does-not-exist'], collect(), 0);
    }

    private function assertSummary(array $filters, $days, int $pageCount): void
    {
        $counts = [];
        foreach (AttendanceStatus::cases() as $status) {
            $counts[$status->value] = $days->where('status', $status)->count();
        }
        $this->get(route('attendance.index', $filters))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('attendance/index')
            ->has('days.data', $pageCount)
            ->where('days.total', $days->count())
            ->where('summary.total', $days->count())
            ->where('summary.counts', $counts)
            ->where('summary.late_minutes', (int) $days->sum('late_minutes'))
            ->where('summary.overtime_minutes', (int) $days->sum('overtime_minutes'))
            ->where('summary.worked_minutes', (int) $days->sum('worked_minutes'))
            ->where('summary.exceptions', $days->filter(fn ($day) => $day->isException())->count())
            ->where('summary.unreviewed', $days->whereNull('reviewed_at')->count()));
    }
}
