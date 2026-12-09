<?php

namespace App\Actions\Attendance;

use App\Models\Device;
use App\Models\Employee;
use App\Models\Setting;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterDevice
{
    /**
     * Register a device and return the plain token exactly once.
     *
     * @return array{device: Device, token: string}
     */
    public function execute(Employee $employee, ?string $name, string $platform = 'web'): array
    {
        $activeCount = $employee->devices()->whereNull('revoked_at')->count();
        $max = (int) Setting::get('max_devices_per_employee', 2);

        if ($activeCount >= $max) {
            throw ValidationException::withMessages([
                'device' => "Batas {$max} perangkat aktif tercapai. Cabut perangkat lama terlebih dahulu.",
            ]);
        }

        $token = Str::random(64);

        $device = $employee->devices()->create([
            'name' => $name ?: 'Perangkat baru',
            'platform' => $platform,
            'token_hash' => hash('sha256', $token),
            'last_seen_at' => now('UTC'),
        ]);

        return ['device' => $device, 'token' => $token];
    }

    public function findActive(Employee $employee, string $plainToken): ?Device
    {
        return $employee->devices()
            ->whereNull('revoked_at')
            ->where('token_hash', hash('sha256', $plainToken))
            ->first();
    }

    public function revoke(Device $device): void
    {
        $device->update(['revoked_at' => now('UTC')]);
    }
}
