<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollSetting extends Model
{
    protected $fillable = [
        'company_id', 'hours_per_day', 'late_factor', 'overtime_weekday_factor',
        'overtime_holiday_factor', 'overtime_day_off_factor', 'rounding',
        'attendance_allowance', 'late_threshold_minutes',
    ];

    protected $casts = [
        'hours_per_day' => 'integer',
        'late_factor' => 'float',
        'overtime_weekday_factor' => 'float',
        'overtime_holiday_factor' => 'float',
        'overtime_day_off_factor' => 'float',
        'rounding' => 'integer',
        'attendance_allowance' => 'integer',
        'late_threshold_minutes' => 'integer',
    ];

    public static function current(): self
    {
        $setting = static::query()->firstOrCreate([], [
            'company_id' => Company::current()?->id ?? 1,
        ]);

        return $setting->refresh();
    }
}
