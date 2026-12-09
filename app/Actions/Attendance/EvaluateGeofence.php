<?php

namespace App\Actions\Attendance;

use App\Actions\Attendance\Data\GeofenceResult;
use App\Models\Setting;
use App\Models\WorkLocation;

class EvaluateGeofence
{
    private const EARTH_RADIUS_M = 6371000;

    public function execute(
        WorkLocation $location,
        ?float $latitude,
        ?float $longitude,
        ?int $accuracyM,
    ): GeofenceResult {
        if (! $location->hasCoordinates()) {
            return new GeofenceResult(false, 0, false, 'Lokasi kerja belum memiliki koordinat atau radius.', 'outside_geofence');
        }

        if ($latitude === null || $longitude === null) {
            return new GeofenceResult(false, 0, false, 'Koordinat perangkat tidak tersedia.', 'outside_geofence');
        }

        $distance = (int) round($this->haversine(
            (float) $location->latitude,
            (float) $location->longitude,
            $latitude,
            $longitude,
        ));

        $threshold = (int) Setting::get('low_accuracy_threshold_m', 100);
        $lowAccuracy = $accuracyM !== null && $accuracyM > $threshold;
        $inside = $distance <= (int) $location->radius_m;

        if (! $inside) {
            return new GeofenceResult(false, $distance, $lowAccuracy, 'Anda berada di luar radius lokasi kerja.', 'outside_geofence');
        }

        if ($lowAccuracy) {
            return new GeofenceResult(true, $distance, true, 'Akurasi GPS rendah, punch akan ditinjau.', 'low_accuracy');
        }

        return new GeofenceResult(true, $distance, false, 'Di dalam radius lokasi kerja.');
    }

    public function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1, sqrt($a)));
    }
}
