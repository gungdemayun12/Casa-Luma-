<?php

namespace App\Actions\Attendance\Data;

final readonly class GeofenceResult
{
    public function __construct(
        public bool $inside,
        public int $distance_m,
        public bool $lowAccuracy,
        public string $reason,
        public ?string $flag = null,
    ) {}
}
