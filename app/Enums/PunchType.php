<?php

namespace App\Enums;

enum PunchType: string
{
    case In = 'in';
    case Out = 'out';

    public function label(): string
    {
        return $this === self::In ? 'Masuk' : 'Pulang';
    }
}
