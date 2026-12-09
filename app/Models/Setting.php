<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'group', 'label'];

    protected $casts = [
        'value' => 'json',
    ];

    public const DEFAULTS = [
        'company_timezone' => 'Asia/Makassar',
        'default_radius_m' => 150,
        'default_late_tolerance_minutes' => 10,
        'default_early_leave_tolerance_minutes' => 5,
        'default_overtime_tolerance_minutes' => 0,
        'absent_after_minutes' => 120,
        'punch_window_before_minutes' => 120,
        'punch_window_after_minutes' => 240,
        'max_devices_per_employee' => 2,
        'correction_window_days' => 7,
        'selfie_retention_days' => 90,
        'minimum_overtime_minutes' => 30,
        'clock_skew_max_seconds' => 300,
        'qr_token_ttl_seconds' => 30,
        'max_offline_punches' => 10,
        'offline_queue_ttl_hours' => 24,
        'payroll_hours_per_day' => 8,
        'payroll_late_factor' => 1.0,
        'payroll_overtime_weekday_factor' => 1.5,
        'payroll_overtime_holiday_factor' => 2.0,
        'payroll_overtime_day_off_factor' => 2.0,
        'payroll_rounding' => 100,
        'attendance_allowance' => 0,
        'late_threshold_minutes' => 10,
        'low_accuracy_threshold_m' => 100,
        'data_consent_version' => '1.0',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $fallback = $default ?? (self::DEFAULTS[$key] ?? null);

        try {
            return Cache::rememberForever('setting:'.$key, function () use ($key, $fallback) {
                $row = static::query()->where('key', $key)->first();

                return $row?->value ?? $fallback;
            });
        } catch (\Throwable) {
            $row = static::query()->where('key', $key)->first();

            return $row?->value ?? $fallback;
        }
    }

    public static function set(string $key, mixed $value, string $group = 'general', ?string $label = null): void
    {
        $row = static::query()->firstOrNew(['key' => $key]);
        $row->value = $value;
        $row->group = $group;
        $row->label = $label ?? $row->label;
        $row->save();

        Cache::forget('setting:'.$key);
    }

    public static function many(array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = self::get($key);
        }

        return $result;
    }

    protected static function booted(): void
    {
        static::saved(fn (self $setting) => Cache::forget('setting:'.$setting->key));
        static::deleted(fn (self $setting) => Cache::forget('setting:'.$setting->key));
    }
}
