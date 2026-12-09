<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Schedule;
use App\Support\Notify\WorkflowNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendAttendanceReminders extends Command
{
    protected $signature = 'attendance:reminders';

    protected $description = 'Kirim pengingat 30 menit sebelum jadwal shift dimulai';

    public function handle(WorkflowNotifier $notifier): int
    {
        $sent = 0;
        $instant = CarbonImmutable::now('UTC');

        foreach (Company::query()->cursor() as $company) {
            $now = $instant->setTimezone($company->timezone ?: config('app.timezone'));
            $until = $now->addMinutes(30);

            $schedules = Schedule::query()
                ->where('company_id', $company->id)
                ->whereDate('work_date', '>=', $now->toDateString())
                ->whereDate('work_date', '<=', $until->toDateString())
                ->where('status', 'published')
                ->select('id')
                ->lazyById();

            foreach ($schedules as $candidate) {
                $sent += DB::transaction(function () use ($candidate, $notifier, $now, $until): int {
                    // Serialize competing command runs, including the notification and its receipt.
                    $schedule = Schedule::query()->with(['employee.user', 'shift'])
                        ->lockForUpdate()->find($candidate->id);

                    if (! $schedule || ! $schedule->isPublished() || ! $schedule->shift
                        || ! $schedule->employee?->user?->is_active) {
                        return 0;
                    }

                    $startsAt = CarbonImmutable::parse(
                        $schedule->work_date->toDateString().' '.$schedule->shift->start_time,
                        $now->getTimezone(),
                    );

                    // Catch up missed scheduler ticks, but never remind after the shift starts.
                    if ($startsAt->lessThanOrEqualTo($now) || $startsAt->greaterThan($until)) {
                        return 0;
                    }

                    $receipt = [
                        'schedule_id' => $schedule->id,
                        'employee_id' => $schedule->employee_id,
                        'shift_starts_at' => $startsAt->utc()->toDateTimeString(),
                    ];

                    if (DB::table('attendance_reminder_deliveries')->where($receipt)->exists()) {
                        return 0;
                    }

                    $notifier->employee(
                        $schedule->employee,
                        'Pengingat shift',
                        'Shift '.$schedule->shift->name.' pada '.$schedule->work_date->translatedFormat('d M Y')
                            .' pukul '.substr((string) $schedule->shift->start_time, 0, 5).'.',
                        '/m',
                        'schedule_reminder',
                    );

                    DB::table('attendance_reminder_deliveries')->insert($receipt + [
                        'sent_at' => $now->utc()->toDateTimeString(),
                    ]);

                    return 1;
                });
            }
        }

        $this->info("Pengingat terkirim: {$sent}.");

        return self::SUCCESS;
    }
}
