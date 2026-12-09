<?php

namespace App\Enums;

enum TrustLevel: string
{
    case Verified = 'verified';
    case Review = 'review';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Verified => 'Terverifikasi',
            self::Review => 'Perlu tinjauan',
            self::Blocked => 'Diblokir',
        };
    }

    public static function fromFlags(array $flags): self
    {
        $high = ['outside_geofence', 'unregistered_device', 'mock_location', 'signature_invalid', 'clock_skew', 'qr_required', 'qr_expired'];
        $medium = ['low_accuracy', 'impossible_travel', 'duplicate_selfie', 'wifi_mismatch', 'reused_qr'];

        if (array_intersect($flags, $high) !== []) {
            return self::Blocked;
        }

        if (array_intersect($flags, $medium) !== []) {
            return self::Review;
        }

        if (in_array('off_schedule', $flags, true)) {
            return self::Review;
        }

        return self::Verified;
    }
}
