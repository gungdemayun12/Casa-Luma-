<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\DetermineNextPunchType;
use App\Actions\Attendance\ProcessPunch;
use App\Actions\Attendance\PunchInput;
use App\Actions\Attendance\RegisterDevice;
use App\Exceptions\PunchRejectedException;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\DataConsent;
use App\Models\Device;
use App\Models\Setting;
use App\Support\Time\CompanyTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MobilePunchController extends Controller
{
    public function registerDevice(Request $request, RegisterDevice $devices): JsonResponse
    {
        abort_unless($request->user()->can('attendance.view.self'), 403, 'Peran Anda tidak memiliki akses perangkat absensi.');
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Akun tidak terhubung dengan data karyawan.');

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', 'string', 'max:32'],
        ]);

        $result = $devices->execute($employee, $data['name'] ?? null, $data['platform'] ?? 'web');

        return response()->json([
            'device' => [
                'id' => $result['device']->id,
                'name' => $result['device']->name,
                'platform' => $result['device']->platform,
            ],
            'token' => $result['token'],
        ], 201);
    }

    public function consent(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403);

        $version = (string) Setting::get('data_consent_version', '1.0');

        DataConsent::query()->updateOrCreate(
            ['employee_id' => $employee->id, 'type' => 'attendance_privacy', 'version' => $version],
            [
                'text' => 'Saya menyetujui pemrosesan data lokasi, foto selfie, dan perangkat untuk keperluan absensi sesuai kebijakan privasi perusahaan.',
                'accepted_at' => now('UTC'),
                'ip_address' => $request->ip(),
            ],
        );

        return response()->json(['accepted' => true, 'version' => $version]);
    }

    public function punch(Request $request, ProcessPunch $processPunch, DetermineNextPunchType $nextPunchType): JsonResponse
    {
        abort_unless($request->user()->can('attendance.view.self'), 403, 'Peran Anda tidak memiliki akses punch absensi.');
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Akun tidak terhubung dengan data karyawan.');

        $version = (string) Setting::get('data_consent_version', '1.0');
        $consent = DataConsent::query()
            ->where('employee_id', $employee->id)
            ->where('type', 'attendance_privacy')
            ->where('version', $version)
            ->exists();

        if (! $consent) {
            return response()->json([
                'message' => 'Persetujuan privasi diperlukan sebelum absen.',
                'error_code' => 'consent_required',
            ], 428);
        }

        $data = $request->validate([
            'type' => ['required', 'in:in,out'],
            'idempotency_key' => ['required', 'uuid'],
            'punched_at' => ['required', 'date'],
            'client_time' => ['nullable', 'date'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'selfie' => ['required', 'image', 'max:5120'],
            'device_token' => ['required', 'string', 'max:128'],
            'signature' => ['required', 'string', 'max:191'],
            'qr_token' => ['nullable', 'string', 'max:1000'],
            'wifi_ssid' => ['nullable', 'string', 'max:120'],
        ]);

        $input = new PunchInput(
            employee: $employee,
            type: $data['type'],
            punchedAt: $data['punched_at'],
            clientTime: $data['client_time'] ?? $data['punched_at'],
            latitude: (float) $data['latitude'],
            longitude: (float) $data['longitude'],
            accuracyM: isset($data['accuracy_m']) ? (int) $data['accuracy_m'] : null,
            selfie: $request->file('selfie'),
            deviceToken: $data['device_token'],
            qrToken: $data['qr_token'] ?? null,
            signature: $data['signature'],
            idempotencyKey: $data['idempotency_key'],
            source: 'pwa',
            ipAddress: $request->ip(),
            userAgent: substr((string) $request->userAgent(), 0, 255),
            wifiSsid: $data['wifi_ssid'] ?? null,
        );

        try {
            $result = $processPunch->execute($input);
        } catch (PunchRejectedException $exception) {
            return response()->json($exception->payload(), $exception->httpStatus);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
                'error_code' => 'validation_failed',
            ], 422);
        }

        $punch = $result['punch'];
        $day = $result['day'];

        return response()->json([
            'replayed' => $result['replayed'],
            'message' => $result['replayed']
                ? 'Punch ini sudah tercatat sebelumnya.'
                : ($data['type'] === 'in' ? 'Absen masuk tercatat.' : 'Absen pulang tercatat.'),
            'punch' => [
                'id' => $punch->id,
                'type' => $punch->type?->value,
                'punched_at' => $punch->punched_at?->toIso8601String(),
                'trust_level' => $punch->trust_level?->value,
                'risk_flags' => $punch->risk_flags ?? [],
                'distance_m' => $punch->distance_m,
            ],
            'day' => $day ? [
                'status' => $day->status?->value,
                'first_in_at' => $day->first_in_at?->toIso8601String(),
                'last_out_at' => $day->last_out_at?->toIso8601String(),
                'late_minutes' => $day->late_minutes,
                'worked_minutes' => $day->worked_minutes,
                'overtime_minutes' => $day->overtime_minutes,
                'trust_level' => $day->trust_level?->value,
                'flags' => $day->flags ?? [],
            ] : null,
            'next_type' => $nextPunchType->execute($employee->id, $punch->work_date->toDateString()),
        ], 201);
    }

    public function today(Request $request, DetermineNextPunchType $nextPunchType): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403);

        $date = CompanyTime::today()->toDateString();
        $day = AttendanceDay::query()
            ->with(['punches' => fn ($q) => $q->orderBy('punched_at')])
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $date)
            ->first();

        $devices = $employee->devices()->whereNull('revoked_at')->get(['id', 'name', 'platform', 'last_seen_at']);

        return response()->json([
            'server_time' => CompanyTime::now()->toIso8601String(),
            'date' => $date,
            'day' => $day ? [
                'id' => $day->id,
                'status' => $day->status?->value,
                'first_in_at' => $day->first_in_at?->toIso8601String(),
                'last_out_at' => $day->last_out_at?->toIso8601String(),
                'late_minutes' => $day->late_minutes,
                'trust_level' => $day->trust_level?->value,
                'flags' => $day->flags ?? [],
                'punches' => $day->punches->map(fn (AttendancePunch $punch) => [
                    'id' => $punch->id,
                    'type' => $punch->type?->value,
                    'punched_at' => $punch->punched_at?->toIso8601String(),
                    'trust_level' => $punch->trust_level?->value,
                ]),
            ] : null,
            'next_type' => $nextPunchType->execute($employee->id, $date),
            'devices' => $devices,
        ]);
    }

    public function myDevices(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403);

        return response()->json([
            'devices' => $employee->devices()
                ->orderByDesc('last_seen_at')
                ->get(['id', 'name', 'platform', 'last_seen_at', 'revoked_at']),
            'max' => (int) Setting::get('max_devices_per_employee', 2),
        ]);
    }

    public function revokeOwnDevice(Request $request, Device $device, RegisterDevice $devices): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee && $device->employee_id === $employee->id, 403);
        abort_if($device->revoked_at !== null, 422, 'Perangkat sudah dicabut.');

        $devices->revoke($device);

        return response()->json(['revoked' => true]);
    }
}
