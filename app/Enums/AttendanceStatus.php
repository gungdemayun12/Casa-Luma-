<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Late = 'late';
    case Absent = 'absent';
    case OnLeave = 'on_leave';
    case Holiday = 'holiday';
    case DayOff = 'day_off';
    case OffSchedule = 'off_schedule';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Hadir',
            self::Late => 'Telat',
            self::Absent => 'Absen',
            self::OnLeave => 'Cuti',
            self::Holiday => 'Libur',
            self::DayOff => 'Hari istirahat',
            self::OffSchedule => 'Tidak terjadwal',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Present => 'success',
            self::Late => 'warning',
            self::Absent => 'danger',
            self::OnLeave => 'info',
            self::Holiday, self::DayOff, self::OffSchedule => 'neutral',
        };
    }

    public function isWorking(): bool
    {
        return in_array($this, [self::Present, self::Late], true);
    }
}
