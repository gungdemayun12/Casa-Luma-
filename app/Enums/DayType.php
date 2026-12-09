<?php

namespace App\Enums;

enum DayType: string
{
    case Workday = 'workday';
    case Holiday = 'holiday';
    case DayOff = 'day_off';

    public function label(): string
    {
        return match ($this) {
            self::Workday => 'Hari kerja',
            self::Holiday => 'Hari libur',
            self::DayOff => 'Hari istirahat',
        };
    }

    public function overtimeFactorKey(): string
    {
        return match ($this) {
            self::Workday => 'overtime_weekday_factor',
            self::Holiday => 'overtime_holiday_factor',
            self::DayOff => 'overtime_day_off_factor',
        };
    }
}
