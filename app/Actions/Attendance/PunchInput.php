<?php

namespace App\Actions\Attendance;

use App\Models\Employee;
use Illuminate\Http\UploadedFile;

final readonly class PunchInput
{
    public function __construct(
        public Employee $employee,
        public string $type,
        public string $punchedAt,
        public ?string $clientTime,
        public ?float $latitude,
        public ?float $longitude,
        public ?int $accuracyM,
        public ?UploadedFile $selfie,
        public ?string $deviceToken,
        public ?string $qrToken,
        public ?string $signature,
        public string $idempotencyKey,
        public string $source = 'pwa',
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?string $wifiSsid = null,
    ) {}
}
