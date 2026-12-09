<?php

namespace App\Actions\Attendance\Data;

use App\Enums\AttendanceStatus;
use Carbon\CarbonImmutable;

final readonly class DailyAttendanceResult
{
    /**
     * @param  array<int, array{in: string, out: ?string, minutes: int}>  $pairs
     * @param  array<int, string>  $flags
     */
    public function __construct(
        public AttendanceStatus $status,
        public ?CarbonImmutable $firstIn,
        public ?CarbonImmutable $lastOut,
        public int $lateMinutes,
        public int $earlyLeaveMinutes,
        public int $workedMinutes,
        public int $overtimeMinutes,
        public int $breakMinutes,
        public array $flags,
        public array $pairs,
    ) {}

    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'first_in_at' => $this->firstIn?->toDateTimeString(),
            'last_out_at' => $this->lastOut?->toDateTimeString(),
            'late_minutes' => $this->lateMinutes,
            'early_leave_minutes' => $this->earlyLeaveMinutes,
            'worked_minutes' => $this->workedMinutes,
            'overtime_minutes' => $this->overtimeMinutes,
            'break_minutes' => $this->breakMinutes,
            'flags' => $this->flags,
            'pairs' => $this->pairs,
        ];
    }
}
