<?php

namespace App\Exceptions;

use App\Enums\TrustLevel;
use Exception;

class PunchRejectedException extends Exception
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 422,
        public readonly array $flags = [],
        public readonly TrustLevel $trustLevel = TrustLevel::Blocked,
        public readonly ?int $punchId = null,
    ) {
        parent::__construct($message);
    }

    public function payload(): array
    {
        return [
            'message' => $this->getMessage(),
            'error_code' => $this->errorCode,
            'risk_flags' => $this->flags,
            'trust_level' => $this->trustLevel->value,
            'punch_id' => $this->punchId,
        ];
    }
}
