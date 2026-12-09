<?php

namespace App\Console\Commands;

use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Models\AttendanceDay;
use App\Models\Schedule;
use App\Models\Setting;
use App\Support\Time\CompanyTime;
use Illuminate\Console\Command;

class MarkAbsent extends Command
{
    protected $signature = 'attendance:mark-absent {--date= : Tanggal kerja (Y-m-d), default hari ini}';

    protected $description = 'Buat baris absen untuk jadwal yang sudah melewati batas absen';

    public function handle(RecalculateAttendanceDay $recalculator): int
    {
        $date = $this->option('date') ?: CompanyTime::today()->toDateString();
        $now = CompanyTime::now();
        $threshold = (int) Setting::get('absent_after_minutes', 120);
        $created = 0;

        $schedules = Schedule::query()
            ->with(['shift', 'employee'])
            ->whereDate('work_date', $date)
            ->where('status', 'published')
            ->get();

        foreach ($schedules as $schedule) {
            if (! $schedule->shift || ! $schedule->employee) {
                continue;
            }

            $cutoff = $schedule->shift->startAt($schedule->work_date->toDateString())->addMinutes($threshold);
            if ($now->lessThan($cutoff)) {
                continue;
            }

            $exists = AttendanceDay::query()
                ->where('employee_id', $schedule->employee_id)
                ->whereDate('work_date', $date)
                ->exists();

            if ($exists) {
                continue;
            }

            $day = $recalculator->execute($schedule->employee, $date, true);
            if ($day) {
                $created++;
            }
        }

        $this->info("Absen ditandai: {$created} karyawan untuk {$date}.");

        return self::SUCCESS;
    }
}
