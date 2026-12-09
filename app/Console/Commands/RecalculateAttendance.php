<?php

namespace App\Console\Commands;

use App\Actions\Attendance\RecalculateAttendanceDay;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\Schedule;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class RecalculateAttendance extends Command
{
    protected $signature = 'attendance:recalculate {from? : Tanggal mulai Y-m-d} {to? : Tanggal akhir Y-m-d} {--employee= : ID karyawan}';

    protected $description = 'Hitung ulang absensi harian dari punch, cuti, lembur, dan koreksi';

    public function handle(RecalculateAttendanceDay $recalculator): int
    {
        $from = CarbonImmutable::parse($this->argument('from') ?: CompanyTime::today()->subDay()->toDateString());
        $to = CarbonImmutable::parse($this->argument('to') ?: CompanyTime::today()->toDateString());

        if ($from->greaterThan($to)) {
            $this->error('Tanggal mulai harus sebelum tanggal akhir.');

            return self::FAILURE;
        }

        $employees = Employee::query()
            ->when($this->option('employee'), fn ($q, $id) => $q->whereKey($id))
            ->where('status', 'active')
            ->get();

        $processed = 0;
        foreach ($employees as $employee) {
            for ($date = $from->copy(); $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
                $hasContext = Schedule::query()
                    ->where('employee_id', $employee->id)
                    ->whereDate('work_date', $date->toDateString())
                    ->exists()
                    || AttendanceDay::query()
                        ->where('employee_id', $employee->id)
                        ->whereDate('work_date', $date->toDateString())
                        ->exists();

                if (! $hasContext) {
                    continue;
                }

                $recalculator->execute($employee, $date->toDateString(), true);
                $processed++;
            }
        }

        $this->info("Rekalkulasi selesai: {$processed} hari karyawan diproses.");

        return self::SUCCESS;
    }
}
