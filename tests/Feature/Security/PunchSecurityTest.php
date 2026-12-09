<?php

namespace Tests\Feature\Security;

use App\Actions\Attendance\LocationProofTokens;
use App\Actions\Attendance\RegisterDevice;
use App\Models\AttendancePunch;
use App\Models\DataConsent;
use App\Models\Device;
use App\Models\LocationProofToken;
use App\Models\Schedule;
use App\Models\WorkLocation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * PRD 7.2 and section 11: punches must be idempotent, signed, bound to a
 * registered device, inside the geofence, and (when required) carry a fresh
 * single-use QR token. The server clock always wins.
 */
class PunchSecurityTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    private const DATE = '2026-03-10';

    private const PUNCH_AT = '2026-03-10T08:05:00+08:00';

    private string $deviceToken;

    private Device $device;

    private string $selfiePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-03-10 08:05:00', 'Asia/Makassar'));

        $this->makeSchedule($this->employee, self::DATE);

        $registered = app(RegisterDevice::class)->execute($this->employee, 'Ponsel Uji', 'web');
        $this->device = $registered['device'];
        $this->deviceToken = $registered['token'];

        DataConsent::query()->create([
            'employee_id' => $this->employee->id,
            'type' => 'attendance_privacy',
            'version' => '1.0',
            'text' => 'Persetujuan uji.',
            'accepted_at' => now('UTC'),
        ]);

        $this->selfiePath = tempnam(sys_get_temp_dir(), 'hadir-selfie').'.jpg';
        $image = imagecreatetruecolor(20, 20);
        imagejpeg($image, $this->selfiePath);
        imagedestroy($image);
    }

    protected function tearDown(): void
    {
        if (isset($this->selfiePath) && file_exists($this->selfiePath)) {
            @unlink($this->selfiePath);
        }

        parent::tearDown();
    }

    public function test_a_valid_punch_is_accepted_and_creates_an_attendance_day(): void
    {
        $this->postPunch()
            ->assertCreated()
            ->assertJsonPath('punch.type', 'in')
            ->assertJsonPath('next_type', 'out')
            ->assertJsonPath('punch.punched_at', '2026-03-10T00:05:00+00:00')
            ->assertJsonPath('day.first_in_at', '2026-03-10T00:05:00+00:00')
            ->assertJsonPath('replayed', false);

        $this->assertSame(1, AttendancePunch::query()->where('status', 'accepted')->count());
        $this->assertDatabaseHas('attendance_days', [
            'employee_id' => $this->employee->id,
            'work_date' => self::DATE.' 00:00:00',
        ]);
    }

    public function test_low_accuracy_gps_inside_the_geofence_is_accepted_for_review(): void
    {
        $this->postPunch($this->punchPayload(['accuracy_m' => 178]))
            ->assertCreated()
            ->assertJsonPath('punch.risk_flags.0', 'low_accuracy')
            ->assertJsonPath('next_type', 'out');
    }

    public function test_employee_can_only_punch_in_then_out_once_per_workday(): void
    {
        $this->postPunch()->assertCreated();

        $this->postPunch($this->punchPayload(['type' => 'out']))
            ->assertCreated()
            ->assertJsonPath('next_type', null);

        $this->postPunch()
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'punch_sequence_invalid')
            ->assertJsonPath('message', 'Absen masuk dan pulang hari ini sudah tercatat. Hubungi HR jika perlu koreksi.');

        $this->assertSame(2, AttendancePunch::query()->where('status', 'accepted')->count());
    }

    public function test_employee_cannot_punch_out_before_punching_in(): void
    {
        $this->postPunch($this->punchPayload(['type' => 'out']))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'punch_sequence_invalid');

        $this->assertSame(0, AttendancePunch::query()->where('status', 'accepted')->count());
    }

    public function test_replaying_the_same_idempotency_key_returns_the_same_punch(): void
    {
        $payload = $this->punchPayload();

        $this->postPunch($payload)->assertCreated()->assertJsonPath('replayed', false);
        $this->postPunch($payload)->assertCreated()->assertJsonPath('replayed', true);

        $this->assertSame(1, AttendancePunch::query()->count());
    }

    public function test_another_employee_cannot_replay_an_existing_punch_even_with_a_matching_payload_or_legacy_null_hash(): void
    {
        $payload = $this->punchPayload();
        $this->postPunch($payload)->assertCreated();
        $original = AttendancePunch::query()->firstOrFail();
        $originalHash = $original->payload_hash;

        DataConsent::query()->create([
            'employee_id' => $this->teammate->id,
            'type' => 'attendance_privacy',
            'version' => '1.0',
            'text' => 'Persetujuan uji.',
            'accepted_at' => now('UTC'),
        ]);

        foreach (['accepted', 'rejected'] as $status) {
            foreach ([$originalHash, null] as $hash) {
                $original->update(['status' => $status, 'payload_hash' => $hash]);
                $this->actingAsVerified($this->teammate->user)
                    ->post('/m/api/punch', $payload)
                    ->assertStatus(409)
                    ->assertJsonPath('error_code', 'idempotency_conflict')
                    ->assertJsonMissing(['punch_id' => $original->id]);
            }
        }

        $this->assertSame(1, AttendancePunch::query()->count());
        $this->assertSame($this->employee->id, $original->fresh()->employee_id);
    }

    public function test_reusing_an_idempotency_key_with_a_different_payload_conflicts(): void
    {
        $payload = $this->punchPayload();
        $this->postPunch($payload)->assertCreated();

        $conflict = $payload;
        $conflict['type'] = 'out';
        $conflict['signature'] = $this->sign($conflict['idempotency_key'], 'out', $conflict['punched_at']);

        $this->postPunch($conflict)
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'idempotency_conflict');
    }

    public function test_an_invalid_signature_is_rejected(): void
    {
        $payload = $this->punchPayload();
        $payload['signature'] = str_repeat('0', 64);

        $this->postPunch($payload)
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'signature_invalid');

        $this->assertDatabaseHas('attendance_punches', [
            'status' => 'rejected',
            'rejection_code' => 'signature_invalid',
            'signature_valid' => false,
        ]);
    }

    public function test_retrying_a_rejected_punch_with_the_same_selfie_is_not_flagged_as_duplicate(): void
    {
        $rejected = $this->punchPayload();
        $rejected['signature'] = str_repeat('0', 64);

        $this->postPunch($rejected)
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'signature_invalid');

        $this->postPunch($this->punchPayload())
            ->assertCreated()
            ->assertJsonMissing(['duplicate_selfie'])
            ->assertJsonPath('punch.risk_flags', []);

        $this->assertSame(1, AttendancePunch::query()->where('status', 'rejected')->count());
        $this->assertSame(1, AttendancePunch::query()->where('status', 'accepted')->count());
    }

    public function test_a_selfie_matching_a_previously_accepted_punch_is_flagged_for_review(): void
    {
        $this->postPunch()->assertCreated();

        $this->postPunch($this->punchPayload(['type' => 'out']))
            ->assertCreated()
            ->assertJsonPath('punch.risk_flags.0', 'duplicate_selfie')
            ->assertJsonPath('punch.trust_level', 'review');
    }

    public function test_clock_skew_beyond_five_minutes_is_rejected(): void
    {
        $payload = $this->punchPayload();
        $payload['client_time'] = '2026-03-10T09:30:00+08:00';

        $this->postPunch($payload)
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'clock_skew');
    }

    public function test_a_revoked_device_cannot_punch(): void
    {
        app(RegisterDevice::class)->revoke($this->device);

        $this->postPunch()
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'device_not_registered');
    }

    public function test_a_punch_can_be_retried_after_registering_a_replacement_device(): void
    {
        app(RegisterDevice::class)->revoke($this->device);

        $this->postPunch()
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'device_not_registered');

        $replacement = app(RegisterDevice::class)->execute($this->employee, 'Ponsel Uji', 'web');
        $payload = $this->punchPayload([
            'device_token' => $replacement['token'],
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $this->postPunch($payload)
            ->assertCreated()
            ->assertJsonPath('punch.type', 'in');

        $this->assertSame(1, AttendancePunch::query()->where('status', 'accepted')->count());
    }

    public function test_a_punch_outside_the_geofence_is_rejected(): void
    {
        $payload = $this->punchPayload(['latitude' => -6.2000000, 'longitude' => 106.8166667]);

        $this->postPunch($payload)
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'outside_geofence');
    }

    public function test_consent_is_required_before_punching(): void
    {
        DataConsent::query()->delete();

        $this->postPunch()
            ->assertStatus(428)
            ->assertJsonPath('error_code', 'consent_required');
    }

    public function test_a_qr_token_is_single_use(): void
    {
        $location = $this->makeQrLocation();
        $this->pointScheduleTo($location);
        $token = app(LocationProofTokens::class)->generate($location)['token'];

        $this->postPunch($this->punchPayload(['qr_token' => $token]))
            ->assertCreated();

        $this->postPunch($this->punchPayload(['type' => 'out', 'qr_token' => $token]))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'reused_qr');
    }

    public function test_qr_expiry_is_utc_even_when_the_application_timezone_is_not(): void
    {
        $this->assertSame('Asia/Makassar', date_default_timezone_get());
        $location = $this->makeQrLocation();
        $tokens = app(LocationProofTokens::class);
        $generated = $tokens->generate($location, 30);

        $this->assertSame('2026-03-10T00:05:30+00:00', $generated['expires_at']);
        $this->assertDatabaseHas('location_proof_tokens', [
            'token_hash' => hash('sha256', $generated['token']),
            'expires_at' => '2026-03-10 00:05:30',
        ]);

        $this->travel(29)->seconds();
        $this->assertSame('valid', $tokens->verify($generated['token'], $location, false)['status']);
        $this->assertNull(LocationProofToken::query()->firstOrFail()->used_at);

        $this->travel(1)->seconds();
        $this->assertSame('qr_expired', $tokens->verify($generated['token'], $location)['status']);
        $this->assertNull(LocationProofToken::query()->firstOrFail()->used_at);
    }

    public function test_a_database_expired_qr_token_is_rejected_even_with_a_future_signed_expiry(): void
    {
        $location = $this->makeQrLocation();
        $tokens = app(LocationProofTokens::class);
        $token = $tokens->generate($location, 30)['token'];

        LocationProofToken::query()->where('token_hash', hash('sha256', $token))->update([
            'expires_at' => now('UTC'),
        ]);

        $this->assertSame('qr_expired', $tokens->verify($token, $location)['status']);
        $this->assertNull(LocationProofToken::query()->firstOrFail()->used_at);
    }

    public function test_multiple_qr_preflight_checks_do_not_allow_multiple_consumers(): void
    {
        $location = $this->makeQrLocation();
        $tokens = app(LocationProofTokens::class);
        $token = $tokens->generate($location)['token'];

        $this->assertSame('valid', $tokens->verify($token, $location, false)['status']);
        $this->assertSame('valid', $tokens->verify($token, $location, false)['status']);
        $this->assertNull(LocationProofToken::query()->firstOrFail()->used_at);
        $this->assertSame('valid', $tokens->verify($token, $location)['status']);
        $usedAt = LocationProofToken::query()->firstOrFail()->getRawOriginal('used_at');
        $this->assertNotNull($usedAt);

        $this->travel(1)->seconds();
        $this->assertSame('reused_qr', $tokens->verify($token, $location)['status']);
        $this->assertSame('reused_qr', $tokens->verify($token, $location, false)['status']);
        $this->assertSame($usedAt, LocationProofToken::query()->firstOrFail()->getRawOriginal('used_at'));
    }

    public function test_qr_consumption_cannot_overwrite_a_claim_made_after_the_token_was_read(): void
    {
        $location = $this->makeQrLocation();
        $tokens = app(LocationProofTokens::class);
        $token = $tokens->generate($location)['token'];
        $competingClaim = now('UTC')->subSecond()->format('Y-m-d H:i:s');
        $interleaved = false;

        // Simulate a competing request claiming the token after hydration,
        // leaving this verifier with a stale model whose used_at is still null.
        LocationProofToken::retrieved(function (LocationProofToken $row) use (&$interleaved, $competingClaim): void {
            if (! $interleaved) {
                $interleaved = true;
                LocationProofToken::query()->whereKey($row->id)->update(['used_at' => $competingClaim]);
            }
        });

        $this->assertSame('reused_qr', $tokens->verify($token, $location)['status']);
        $this->assertTrue($interleaved);
        $this->assertSame($competingClaim, LocationProofToken::query()->firstOrFail()->getRawOriginal('used_at'));
    }

    public function test_an_expired_qr_token_is_rejected(): void
    {
        $location = $this->makeQrLocation();
        $this->pointScheduleTo($location);
        $token = app(LocationProofTokens::class)->generate($location, -60)['token'];

        $this->postPunch($this->punchPayload(['qr_token' => $token]))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'qr_expired');
    }

    public function test_a_location_that_requires_qr_rejects_a_punch_without_one(): void
    {
        $location = $this->makeQrLocation();
        $this->pointScheduleTo($location);

        $this->postPunch()
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'qr_required');
    }

    public static function checkInBoundaries(): array
    {
        return [
            'late during day shift' => [false, '2026-03-10T16:59:59+08:00', true],
            'day exact end' => [false, '2026-03-10T17:00:00+08:00', false],
            'day extended window' => [false, '2026-03-10T18:00:00+08:00', false],
            'day beyond mapping window' => [false, '2026-03-10T21:00:01+08:00', false],
            'overnight before end' => [true, '2026-03-11T05:59:59+08:00', true],
            'overnight exact end' => [true, '2026-03-11T06:00:00+08:00', false],
            'overnight extended window' => [true, '2026-03-11T07:00:00+08:00', false],
            'overnight beyond mapping window' => [true, '2026-03-11T10:00:01+08:00', false],
        ];
    }

    #[DataProvider('checkInBoundaries')]
    public function test_check_in_closes_at_shift_end_including_overnight_and_unmapped_fallback(bool $overnight, string $time, bool $allowed): void
    {
        if ($overnight) {
            $this->shift->update(['start_time' => '22:00:00', 'end_time' => '06:00:00', 'crosses_midnight' => true]);
        }
        $this->travelTo(CarbonImmutable::parse($time));
        $response = $this->postPunch($this->punchPayload(['punched_at' => $time]));

        if ($allowed) {
            $response->assertCreated()->assertJsonPath('day.status', 'late');
            $this->assertSame(1, AttendancePunch::query()->where('status', 'accepted')->count());
        } else {
            $response->assertStatus(422)->assertJsonPath('error_code', 'check_in_closed');
            $this->assertSame(0, AttendancePunch::query()->where('status', 'accepted')->count());
        }
    }

    public function test_checkout_keeps_the_extended_window_and_replay_still_works_after_shift_end(): void
    {
        $payload = $this->punchPayload();
        $this->postPunch($payload)->assertCreated();
        $time = '2026-03-10T21:00:00+08:00';
        $this->travelTo(CarbonImmutable::parse($time));
        $this->withSession(['last_activity_at' => now()->timestamp]);
        $this->postPunch($payload)->assertCreated()->assertJsonPath('replayed', true);
        $this->postPunch($this->punchPayload(['type' => 'out', 'punched_at' => $time]))->assertCreated();
    }

    public function test_unscheduled_employee_retains_existing_off_schedule_review_policy(): void
    {
        Schedule::query()->where('employee_id', $this->employee->id)->delete();
        $this->postPunch()->assertCreated()->assertJsonPath('day.status', 'off_schedule');
    }

    public function test_rejected_signature_does_not_consume_a_valid_qr_token_and_retry_can_succeed(): void
    {
        $location = $this->makeQrLocation();
        $this->pointScheduleTo($location);
        $token = app(LocationProofTokens::class)->generate($location)['token'];
        $this->postPunch($this->punchPayload(['qr_token' => $token, 'signature' => str_repeat('0', 64)]))
            ->assertStatus(422)->assertJsonPath('error_code', 'signature_invalid');
        $this->assertNull(LocationProofToken::query()->firstOrFail()->used_at);

        $this->postPunch($this->punchPayload(['qr_token' => $token]))
            ->assertCreated()
            ->assertJsonPath('replayed', false);

        $this->assertNotNull(LocationProofToken::query()->firstOrFail()->used_at);
        $this->assertSame(1, AttendancePunch::query()->where('status', 'accepted')->count());
    }

    private function pointScheduleTo(WorkLocation $location): void
    {
        Schedule::query()
            ->where('employee_id', $this->employee->id)
            ->whereDate('work_date', self::DATE)
            ->update(['work_location_id' => $location->id]);
    }

    private function makeQrLocation(): WorkLocation
    {
        return WorkLocation::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Gudang QR',
            'address' => 'Jalan Pengujian 2',
            'latitude' => -5.1476650,
            'longitude' => 119.4327320,
            'radius_m' => 150,
            'mode' => 'gps_and_qr',
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function punchPayload(array $overrides = []): array
    {
        $idempotencyKey = $overrides['idempotency_key'] ?? (string) Str::uuid();
        $type = $overrides['type'] ?? 'in';
        $punchedAt = $overrides['punched_at'] ?? self::PUNCH_AT;
        $latitude = $overrides['latitude'] ?? -5.1476650;
        $longitude = $overrides['longitude'] ?? 119.4327320;
        $accuracy = $overrides['accuracy_m'] ?? 15;
        $deviceToken = $overrides['device_token'] ?? $this->deviceToken;

        return [
            'type' => $type,
            'idempotency_key' => $idempotencyKey,
            'punched_at' => $punchedAt,
            'client_time' => $overrides['client_time'] ?? $punchedAt,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy_m' => $accuracy,
            'selfie' => new UploadedFile($this->selfiePath, 'selfie.jpg', 'image/jpeg', null, true),
            'device_token' => $deviceToken,
            'signature' => $overrides['signature'] ?? $this->sign($idempotencyKey, $type, $punchedAt, $latitude, $longitude, $accuracy, $deviceToken),
            'qr_token' => $overrides['qr_token'] ?? null,
        ];
    }

    private function sign(
        string $idempotencyKey,
        string $type,
        string $punchedAt,
        mixed $latitude = -5.1476650,
        mixed $longitude = 119.4327320,
        mixed $accuracy = 15,
        ?string $deviceToken = null,
    ): string {
        $lat = $latitude !== null ? number_format((float) $latitude, 7, '.', '') : '';
        $lon = $longitude !== null ? number_format((float) $longitude, 7, '.', '') : '';
        $acc = $accuracy !== null ? (string) (int) $accuracy : '';

        $canonical = implode('|', [
            $idempotencyKey,
            $type,
            $punchedAt,
            $lat,
            $lon,
            $acc,
        ]);

        return hash_hmac('sha256', $canonical, $deviceToken ?? $this->deviceToken);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function postPunch(?array $payload = null)
    {
        return $this->actingAsVerified($this->employeeUser)
            ->post('/m/api/punch', $payload ?? $this->punchPayload());
    }
}
