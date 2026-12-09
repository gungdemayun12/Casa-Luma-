<?php

namespace App\Actions\Attendance;

use App\Enums\PunchType;
use App\Enums\TrustLevel;
use App\Exceptions\PunchRejectedException;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Employee;
use App\Models\PeriodLock;
use App\Models\Schedule;
use App\Models\Setting;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ProcessPunch
{
    public function __construct(
        private readonly MapPunchToSchedule $mapper,
        private readonly EvaluateGeofence $geofence,
        private readonly EvaluateRisk $risk,
        private readonly RecalculateAttendanceDay $recalculator,
        private readonly RegisterDevice $devices,
        private readonly StoreSelfie $selfies,
        private readonly LocationProofTokens $tokens,
        private readonly DetermineNextPunchType $nextPunchType,
    ) {}

    /**
     * @return array{punch: AttendancePunch, replayed: bool, day: mixed}
     */
    public function execute(PunchInput $input): array
    {
        $serverNow = CarbonImmutable::now('UTC');
        $type = PunchType::from($input->type);
        $payloadHash = $this->payloadHash($input);

        $replay = $this->replayIfExists($input, $payloadHash);
        if ($replay !== null) {
            return $replay;
        }

        $flags = [];
        $reject = null;

        // Clock skew: server time always wins.
        if ($input->clientTime) {
            $client = CarbonImmutable::parse($input->clientTime);
            $skew = abs($client->diffInSeconds($serverNow, false));
            if ($skew > (int) Setting::get('clock_skew_max_seconds', 300)) {
                $flags[] = 'clock_skew';
                $reject ??= ['clock_skew', 'Jam perangkat menyimpang lebih dari 5 menit dari jam server.', 422];
            }
        }

        // Device binding.
        $device = null;
        if ($input->deviceToken) {
            $device = $this->devices->findActive($input->employee, $input->deviceToken);
        }

        if (! $device) {
            $flags[] = 'unregistered_device';
            $reject ??= ['device_not_registered', 'Perangkat tidak terdaftar atau sudah dicabut.', 423];
        }

        // Payload signature using the device token as the HMAC key.
        if ($device) {
            $expected = $this->signatureFor($input);
            if (! $input->signature || ! hash_equals($expected, $input->signature)) {
                $flags[] = 'signature_invalid';
                $reject ??= ['signature_invalid', 'Tanda tangan payload punch tidak valid.', 422];
            }
        }

        $schedule = $this->mapper->execute($input->employee->id, $serverNow);

        // Resolve the shift work date, not the calendar date (overnight shifts).
        $workDate = $schedule?->work_date->toDateString()
            ?? $serverNow->setTimezone(CompanyTime::timezone())->toDateString();
        $this->assertPunchTypeAllowed($input->employee->id, $workDate, $type);

        if (PeriodLock::isDateLocked($workDate)) {
            $reject = ['period_locked', 'Periode absensi ini sudah dikunci.', 422];
        }

        // Check-in closes at the shift end; checkout retains the extended window.
        if ($type === PunchType::In) {
            $companyNow = $serverNow->setTimezone(CompanyTime::timezone());
            $checkInSchedules = $schedule ? collect([$schedule]) : Schedule::query()
                ->with('shift')
                ->where('employee_id', $input->employee->id)
                ->whereDate('work_date', '>=', $companyNow->subDay()->toDateString())
                ->whereDate('work_date', '<=', $companyNow->toDateString())
                ->get();

            foreach ($checkInSchedules as $candidate) {
                $end = $candidate->shift->endAt($candidate->work_date->toDateString());
                if ($companyNow->greaterThanOrEqualTo($end)
                    && ($schedule || $end->isSameDay($companyNow))) {
                    $flags[] = 'off_schedule';
                    $reject ??= ['check_in_closed', 'Absen masuk ditutup saat shift berakhir.', 422];
                    break;
                }
            }
        }

        // Punch outside a published shift window is rejected, not counted as overtime.
        if (! $schedule) {
            $nearby = Schedule::query()
                ->with('shift')
                ->where('employee_id', $input->employee->id)
                ->whereDate('work_date', '>=', $serverNow->setTimezone(CompanyTime::timezone())->subDay()->toDateString())
                ->whereDate('work_date', '<=', $serverNow->setTimezone(CompanyTime::timezone())->addDay()->toDateString())
                ->get();

            foreach ($nearby as $candidate) {
                $date = $candidate->work_date->toDateString();
                $start = $candidate->shift->startAt($date);
                $end = $candidate->shift->endAt($date);
                $windowStart = $start->subMinutes((int) Setting::get('punch_window_before_minutes', 120));
                $windowEnd = $end->addMinutes((int) Setting::get('punch_window_after_minutes', 240));
                $companyNow = $serverNow->setTimezone(CompanyTime::timezone());

                if (! $companyNow->betweenIncluded($windowStart, $windowEnd) && $companyNow->isSameDay($start)) {
                    $flags[] = 'off_schedule';
                    $reject ??= ['outside_window', 'Punch berada di luar jendela jadwal shift.', 422];
                    break;
                }
            }

            if (! in_array('off_schedule', $flags, true) && $reject === null) {
                $flags[] = 'off_schedule';
            }
        }

        if ($input->employee->work_location_id === null && ! $schedule?->work_location_id) {
            $flags[] = 'outside_geofence';
            $reject ??= ['outside_geofence', 'Karyawan belum memiliki lokasi kerja.', 422];
        }

        $location = $schedule?->workLocation ?? $input->employee->workLocation;

        if ($location) {
            $geo = $this->geofence->execute($location, $input->latitude, $input->longitude, $input->accuracyM);
            if ($geo->flag) {
                $flags[] = $geo->flag;
            }

            if (! $geo->inside) {
                $reject ??= ['outside_geofence', $geo->reason, 422];
            }

            if ($location->requiresQr()) {
                if (! $input->qrToken) {
                    $flags[] = 'qr_required';
                    $reject ??= ['qr_required', 'Lokasi ini mewajibkan pemindaian QR.', 422];
                } else {
                    $verification = $this->tokens->verify($input->qrToken, $location, false);
                    if ($verification['status'] !== 'valid') {
                        $flags[] = $verification['status'] === 'reused_qr' ? 'reused_qr' : $verification['status'];
                        $reject ??= [$verification['status'], $verification['message'], 422];
                    }
                }
            }

            if ($location->requiresWifi()) {
                $ssidMatches = $location->wifi_ssid === null || $location->wifi_ssid === $input->wifiSsid;
                if (! $ssidMatches) {
                    $flags[] = 'wifi_mismatch';
                }
            }
        }

        $selfie = null;
        if ($input->selfie) {
            $selfie = $this->selfies->execute($input->selfie, $input->employee->id);
            $duplicate = AttendancePunch::query()
                ->where('employee_id', $input->employee->id)
                ->where('status', 'accepted')
                ->where('selfie_hash', $selfie['hash'])
                ->where('punched_at', '>=', now('UTC')->subDays(30))
                ->exists();

            if ($duplicate) {
                $flags[] = 'duplicate_selfie';
            }
        }

        if ($reject) {
            [$code, $message, $status] = $reject;
            $punch = $this->persist($input, $type, $serverNow, $schedule, $device, $location, $selfie, $flags, $payloadHash, 'rejected', $code);

            AuditLog::record('attendance.punch_rejected', $punch, [], [
                'employee_id' => $input->employee->id,
                'type' => $type->value,
                'code' => $code,
                'flags' => $flags,
            ]);

            throw new PunchRejectedException($code, $message, $status, $flags, TrustLevel::Blocked, $punch->id);
        }

        $evaluation = $this->risk->execute($this->facts($flags));

        return DB::transaction(function () use ($input, $type, $serverNow, $schedule, $device, $location, $selfie, $evaluation, $payloadHash, $workDate): array {
            Employee::query()->whereKey($input->employee->id)->lockForUpdate()->firstOrFail();
            $replay = $this->replayIfExists($input, $payloadHash);
            if ($replay !== null) {
                return $replay;
            }

            $this->assertPunchTypeAllowed($input->employee->id, $workDate, $type);

            if ($location?->requiresQr() && $input->qrToken) {
                $verification = $this->tokens->verify($input->qrToken, $location);
                if ($verification['status'] !== 'valid') {
                    throw new PunchRejectedException(
                        $verification['status'],
                        $verification['message'],
                        422,
                        [$verification['status']],
                        TrustLevel::Blocked,
                    );
                }
            }

            $punch = $this->persist(
                $input,
                $type,
                $serverNow,
                $schedule,
                $device,
                $location,
                $selfie,
                $evaluation->flags,
                $payloadHash,
                'accepted',
                null,
                $evaluation->trustLevel,
            );

            $punch->update(['work_date' => $workDate]);
            $day = $this->recalculator->execute($input->employee, $workDate);
            if ($day && $punch->attendance_day_id === null) {
                $punch->update(['attendance_day_id' => $day->id]);
            }

            AuditLog::record('attendance.punch_accepted', $punch, [], [
                'employee_id' => $input->employee->id,
                'type' => $type->value,
                'work_date' => $workDate,
                'trust_level' => $evaluation->trustLevel->value,
                'flags' => $evaluation->flags,
            ]);

            return ['punch' => $punch->fresh(['attendanceDay', 'schedule.shift']), 'replayed' => false, 'day' => $day];
        });
    }

    /**
     * @return array{punch: AttendancePunch, replayed: bool, day: mixed}|null
     */
    private function replayIfExists(PunchInput $input, string $payloadHash): ?array
    {
        $existing = AttendancePunch::query()->where('idempotency_key', $input->idempotencyKey)->first();
        if (! $existing) {
            return null;
        }

        // Keys are globally unique, but replay responses belong only to their owner.
        // Check ownership before exposing either accepted or rejected punch details.
        if ((int) $existing->employee_id !== (int) $input->employee->id
            || ($existing->payload_hash !== null && $existing->payload_hash !== $payloadHash)) {
            throw new PunchRejectedException('idempotency_conflict', 'Kunci idempotensi sudah dipakai dengan isi berbeda.', 409);
        }

        if ($existing->status === 'rejected') {
            throw new PunchRejectedException(
                $existing->rejection_code ?? 'rejected',
                'Punch ini sebelumnya ditolak. Silakan ajukan koreksi atau coba lagi.',
                422,
                $existing->risk_flags ?? [],
                $existing->trust_level ?? TrustLevel::Blocked,
                $existing->id,
            );
        }

        return ['punch' => $existing, 'replayed' => true, 'day' => $existing->attendanceDay];
    }

    private function assertPunchTypeAllowed(int $employeeId, string $workDate, PunchType $type): void
    {
        $nextType = $this->nextPunchType->execute($employeeId, $workDate);
        if ($nextType === $type->value) {
            return;
        }

        $message = match ($nextType) {
            'out' => 'Absen masuk sudah tercatat. Punch berikutnya adalah absen pulang.',
            'in' => 'Absen pulang tidak dapat dilakukan sebelum absen masuk.',
            default => 'Absen masuk dan pulang hari ini sudah tercatat. Hubungi HR jika perlu koreksi.',
        };

        throw new PunchRejectedException('punch_sequence_invalid', $message, 422);
    }

    private function persist(
        PunchInput $input,
        PunchType $type,
        CarbonImmutable $serverNow,
        ?Schedule $schedule,
        ?Device $device,
        $location,
        ?array $selfie,
        array $flags,
        string $payloadHash,
        string $status,
        ?string $rejectionCode,
        ?TrustLevel $trust = null,
    ): AttendancePunch {
        $distance = null;
        if ($location && $input->latitude !== null && $input->longitude !== null) {
            $distance = (int) round($this->geofence->haversine(
                (float) $location->latitude,
                (float) $location->longitude,
                $input->latitude,
                $input->longitude,
            ));
        }

        $skew = null;
        if ($input->clientTime) {
            $skew = (int) CarbonImmutable::parse($input->clientTime)->diffInSeconds($serverNow, false) * -1;
        }

        return AttendancePunch::query()->create([
            'employee_id' => $input->employee->id,
            'schedule_id' => $schedule?->id,
            'device_id' => $device?->id,
            'type' => $type->value,
            'punched_at' => $serverNow,
            'work_date' => $schedule?->work_date?->toDateString()
                ?? $serverNow->setTimezone(CompanyTime::timezone())->toDateString(),
            'latitude' => $input->latitude,
            'longitude' => $input->longitude,
            'accuracy_m' => $input->accuracyM,
            'distance_m' => $distance,
            'selfie_path' => $selfie['path'] ?? null,
            'selfie_hash' => $selfie['hash'] ?? null,
            'qr_token_hash' => $input->qrToken ? hash('sha256', $input->qrToken) : null,
            'clock_skew_seconds' => $skew,
            'signature_valid' => $device !== null && $input->signature !== null
                && hash_equals($this->signatureFor($input), $input->signature),
            'signature' => $input->signature ? substr($input->signature, 0, 191) : null,
            'risk_flags' => array_values(array_unique($flags)),
            'trust_level' => ($trust ?? TrustLevel::fromFlags($flags))->value,
            'status' => $status,
            'rejection_code' => $rejectionCode,
            'idempotency_key' => $input->idempotencyKey,
            'payload_hash' => $payloadHash,
            'source' => $input->source,
            'ip_address' => $input->ipAddress,
            'user_agent' => $input->userAgent,
        ]);
    }

    private function payloadHash(PunchInput $input): string
    {
        $selfiePart = $input->selfie ? hash_file('sha256', $input->selfie->getRealPath()) : '';

        return hash('sha256', implode('|', [
            $input->type,
            $input->clientTime ?? '',
            (string) $input->latitude,
            (string) $input->longitude,
            (string) $input->accuracyM,
            $selfiePart,
            $input->idempotencyKey,
        ]));
    }

    private function signatureFor(PunchInput $input): string
    {
        $lat = $input->latitude !== null ? number_format($input->latitude, 7, '.', '') : '';
        $lon = $input->longitude !== null ? number_format($input->longitude, 7, '.', '') : '';
        $acc = $input->accuracyM !== null ? (string) $input->accuracyM : '';

        $canonical = implode('|', [
            $input->idempotencyKey,
            $input->type,
            $input->punchedAt,
            $lat,
            $lon,
            $acc,
        ]);

        return hash_hmac('sha256', $canonical, (string) $input->deviceToken);
    }

    /** @param array<int, string> $flags */
    private function facts(array $flags): array
    {
        $allowed = [
            'outside_geofence', 'unregistered_device', 'mock_location', 'signature_invalid',
            'clock_skew', 'qr_required', 'qr_expired', 'low_accuracy', 'impossible_travel',
            'duplicate_selfie', 'wifi_mismatch', 'reused_qr', 'off_schedule', 'vpn_or_proxy',
        ];

        $facts = [];
        foreach ($allowed as $flag) {
            $facts[$flag] = in_array($flag, $flags, true);
        }

        return $facts;
    }
}
