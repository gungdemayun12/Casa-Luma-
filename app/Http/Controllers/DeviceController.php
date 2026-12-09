<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\RegisterDevice;
use App\Models\AuditLog;
use App\Models\Device;
use App\Support\Access\DataScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('device.view'), 403);

        $user = $request->user();
        $scope = DataScope::employeeIds($user);

        // Device management follows the device scope, not the employee directory
        // scope: a manager may hold `device.view` without `employee.view.team`,
        // and must then only ever reach their own devices.
        if (! $user->can('device.view.any')) {
            $scope = $user->employee ? [$user->employee->id] : [0];
        }

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'status' => (string) $request->query('status', ''),
        ];

        $devices = Device::query()
            ->with('employee:id,name,employee_code')
            ->when($scope !== [], fn ($q) => $q->whereIn('employee_id', $scope))
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('name', 'like', $term)
                        ->orWhere('platform', 'like', $term)
                        ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $term)->orWhere('employee_code', 'like', $term));
                });
            })
            ->when($filters['status'] === 'active', fn ($q) => $q->whereNull('revoked_at'))
            ->when($filters['status'] === 'revoked', fn ($q) => $q->whereNotNull('revoked_at'))
            ->orderByDesc('last_seen_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Device $device) => [
                'id' => $device->id,
                'name' => $device->name,
                'platform' => $device->platform,
                'employee' => $device->employee?->only(['id', 'name', 'employee_code']),
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'revoked_at' => $device->revoked_at?->toIso8601String(),
                'created_at' => $device->created_at?->toIso8601String(),
                'can_revoke' => $device->revoked_at === null
                    && ($user->can('device.revoke') || $device->employee_id === $user->employee?->id),
            ]);

        return Inertia::render('devices/index', [
            'devices' => $devices,
            'filters' => $filters,
            'canRevoke' => $user->can('device.revoke'),
            'ownEmployeeId' => $user->employee?->id,
        ]);
    }

    public function revoke(Request $request, Device $device, RegisterDevice $devices): RedirectResponse
    {
        abort_unless($request->user()->can('device.view'), 403);
        abort_unless(
            $request->user()->can('device.revoke') || $device->employee_id === $request->user()->employee?->id,
            403,
        );

        abort_unless(DataScope::canSeeEmployee($request->user(), $device->employee), 404);

        if ($device->revoked_at !== null) {
            return back()->with('error', 'Perangkat ini sudah dicabut.');
        }

        $devices->revoke($device);
        AuditLog::record('device.revoked', $device, ['revoked_at' => null], ['revoked_at' => now('UTC')->toIso8601String()]);

        return back()->with('success', 'Perangkat dicabut. Perangkat harus mendaftar ulang untuk absen.');
    }
}
