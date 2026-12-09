<?php

namespace App\Actions\Attendance;

use App\Actions\Attendance\Data\RiskEvaluation;
use App\Enums\TrustLevel;

class EvaluateRisk
{
    /**
     * Facts are booleans keyed by the risk flag names in PRD 7.7.
     *
     * @param  array<string, bool>  $facts
     */
    public function execute(array $facts): RiskEvaluation
    {
        $flags = [];
        foreach ($facts as $flag => $present) {
            if ($present) {
                $flags[] = $flag;
            }
        }

        $flags = array_values(array_unique($flags));

        return new RiskEvaluation($flags, TrustLevel::fromFlags($flags));
    }

    public function isHigh(string $flag): bool
    {
        return in_array($flag, [
            'outside_geofence', 'unregistered_device', 'mock_location',
            'signature_invalid', 'clock_skew', 'qr_required', 'qr_expired',
        ], true);
    }
}
