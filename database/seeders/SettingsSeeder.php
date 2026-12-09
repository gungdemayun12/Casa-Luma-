<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            'attendance' => [
                'company_timezone', 'default_radius_m', 'default_late_tolerance_minutes',
                'default_early_leave_tolerance_minutes', 'default_overtime_tolerance_minutes',
                'absent_after_minutes', 'punch_window_before_minutes', 'punch_window_after_minutes',
                'clock_skew_max_seconds', 'qr_token_ttl_seconds', 'low_accuracy_threshold_m',
                'minimum_overtime_minutes', 'correction_window_days',
            ],
            'device' => ['max_devices_per_employee'],
            'privacy' => ['selfie_retention_days', 'data_consent_version'],
            'offline' => ['max_offline_punches', 'offline_queue_ttl_hours'],
            'payroll' => [
                'payroll_hours_per_day', 'payroll_late_factor', 'payroll_overtime_weekday_factor',
                'payroll_overtime_holiday_factor', 'payroll_overtime_day_off_factor',
                'payroll_rounding', 'attendance_allowance', 'late_threshold_minutes',
            ],
        ];

        foreach ($groups as $group => $keys) {
            foreach ($keys as $key) {
                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => Setting::DEFAULTS[$key] ?? null, 'group' => $group, 'label' => str($key)->replace('_', ' ')->title()],
                );
            }
        }
    }
}
