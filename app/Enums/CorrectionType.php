<?php

namespace App\Enums;

enum CorrectionType: string
{
    case MissingIn = 'missing_in';
    case MissingOut = 'missing_out';
    case WrongTime = 'wrong_time';
    case WrongLocation = 'wrong_location';

    public function label(): string
    {
        return match ($this) {
            self::MissingIn => 'Lupa absen masuk',
            self::MissingOut => 'Lupa absen keluar',
            self::WrongTime => 'Jam salah',
            self::WrongLocation => 'Lokasi salah',
        };
    }
}
