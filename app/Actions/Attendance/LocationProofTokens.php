<?php

namespace App\Actions\Attendance;

use App\Models\LocationProofToken;
use App\Models\Setting;
use App\Models\WorkLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class LocationProofTokens
{
    /**
     * Generate a signed, short-lived token for a work location screen.
     *
     * @return array{token: string, expires_at: string}
     */
    public function generate(WorkLocation $location, ?int $ttlSeconds = null): array
    {
        $ttl = $ttlSeconds ?? (int) Setting::get('qr_token_ttl_seconds', 30);
        $expiresAt = now('UTC')->addSeconds($ttl);

        $payload = $this->base64UrlEncode(json_encode([
            'location_id' => $location->id,
            'nonce' => Str::random(24),
            'exp' => $expiresAt->getTimestamp(),
        ], JSON_UNESCAPED_SLASHES));

        $signature = hash_hmac('sha256', $payload, (string) config('app.key'));
        $token = $payload.'.'.$signature;

        LocationProofToken::query()->create([
            'work_location_id' => $location->id,
            'token_hash' => hash('sha256', $token),
            'signature' => $signature,
            'expires_at' => $expiresAt,
        ]);

        return [
            'token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * @return array{status: string, location_id?: int, message: string}
     */
    public function verify(string $token, WorkLocation $location, bool $consume = true): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return ['status' => 'signature_invalid', 'message' => 'Tanda tangan token QR tidak valid.'];
        }

        [$payload, $signature] = $parts;
        $expected = hash_hmac('sha256', $payload, (string) config('app.key'));

        if (! hash_equals($expected, $signature)) {
            return ['status' => 'signature_invalid', 'message' => 'Tanda tangan token QR tidak valid.'];
        }

        $decoded = json_decode($this->base64UrlDecode($payload) ?: '', true);
        if (! is_array($decoded) || ! isset($decoded['location_id'], $decoded['exp'])) {
            return ['status' => 'signature_invalid', 'message' => 'Isi token QR tidak valid.'];
        }

        if ((int) $decoded['location_id'] !== (int) $location->id) {
            return ['status' => 'qr_location_mismatch', 'message' => 'Token QR bukan untuk lokasi ini.'];
        }

        $now = CarbonImmutable::now('UTC');

        if ((int) $decoded['exp'] <= $now->getTimestamp()) {
            return ['status' => 'qr_expired', 'message' => 'Token QR sudah kedaluwarsa. Pindai ulang.'];
        }

        $row = LocationProofToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->where('work_location_id', $location->id)
            ->first();

        if (! $row) {
            return ['status' => 'signature_invalid', 'message' => 'Token QR tidak dikenal.'];
        }

        if ($row->used_at !== null) {
            return ['status' => 'reused_qr', 'message' => 'Token QR sudah dipakai. Pindai ulang.'];
        }

        // Generation stores a UTC wall time; Eloquent's default datetime cast
        // would interpret this timezone-less database value in the app timezone.
        $expiresAt = CarbonImmutable::parse($row->getRawOriginal('expires_at'), 'UTC');

        if ($expiresAt->lessThanOrEqualTo($now)) {
            return ['status' => 'qr_expired', 'message' => 'Token QR sudah kedaluwarsa. Pindai ulang.'];
        }

        if ($consume) {
            $consumedAt = CarbonImmutable::now('UTC');
            if ((int) $decoded['exp'] <= $consumedAt->getTimestamp()) {
                return ['status' => 'qr_expired', 'message' => 'Token QR sudah kedaluwarsa. Pindai ulang.'];
            }

            $claimed = LocationProofToken::query()
                ->whereKey($row->id)
                ->whereNull('used_at')
                ->where('expires_at', '>', $consumedAt->format('Y-m-d H:i:s'))
                ->update(['used_at' => $consumedAt]);

            if ($claimed !== 1) {
                // Another request may have consumed or expired the token since
                // the read. Never report success unless this request claimed it.
                $current = $row->fresh();
                if ($current === null) {
                    return ['status' => 'signature_invalid', 'message' => 'Token QR tidak dikenal.'];
                }

                if ($current->used_at !== null) {
                    return ['status' => 'reused_qr', 'message' => 'Token QR sudah dipakai. Pindai ulang.'];
                }

                return ['status' => 'qr_expired', 'message' => 'Token QR sudah kedaluwarsa. Pindai ulang.'];
            }
        }

        return ['status' => 'valid', 'location_id' => $location->id, 'message' => 'Token QR valid.'];
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string|false
    {
        return base64_decode(strtr($value, '-_', '+/'), true);
    }
}
