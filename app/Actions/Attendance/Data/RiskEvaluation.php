<?php

namespace App\Actions\Attendance\Data;

use App\Enums\TrustLevel;

final readonly class RiskEvaluation
{
    public function __construct(
        public array $flags,
        public TrustLevel $trustLevel,
    ) {}
}
