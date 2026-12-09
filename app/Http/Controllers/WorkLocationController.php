<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\LocationProofTokens;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\WorkLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkLocationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', WorkLocation::class);

        $locations = WorkLocation::query()
            ->where('company_id', Company::current()?->id)
            ->withCount('employees')
            ->orderBy('name')
            ->get()
            ->map(fn (WorkLocation $location) => [
                'id' => $location->id,
                'name' => $location->name,
                'address' => $location->address,
                'latitude' => $location->latitude !== null ? (float) $location->latitude : null,
                'longitude' => $location->longitude !== null ? (float) $location->longitude : null,
                'radius_m' => $location->radius_m,
                'mode' => $location->mode,
                'wifi_ssid' => $location->wifi_ssid,
                'wifi_bssid' => $location->wifi_bssid,
                'is_active' => $location->is_active,
                'employees_count' => $location->employees_count,
            ]);

        return Inertia::render('locations/index', [
            'locations' => $locations,
            'canManage' => $request->user()->can('org.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', WorkLocation::class);

        $data = $this->validated($request);
        $location = WorkLocation::query()->create([
            'company_id' => Company::current()?->id,
            ...$data,
        ]);

        AuditLog::record('location.created', $location, [], $location->only(['name', 'mode', 'radius_m']));

        return back()->with('success', 'Lokasi kerja ditambahkan.');
    }

    public function update(Request $request, WorkLocation $location): RedirectResponse
    {
        $this->authorize('update', $location);

        $before = $location->only(['name', 'latitude', 'longitude', 'radius_m', 'mode']);
        $location->update($this->validated($request, $location));

        AuditLog::record('location.updated', $location, $before, $location->only(array_keys($before)));

        return back()->with('success', 'Lokasi kerja diperbarui.');
    }

    public function destroy(Request $request, WorkLocation $location): RedirectResponse
    {
        $this->authorize('delete', $location);

        if ($location->employees()->exists()) {
            return back()->with('error', 'Lokasi masih dipakai karyawan. Nonaktifkan saja.');
        }

        $location->update(['is_active' => false]);
        AuditLog::record('location.deactivated', $location, ['is_active' => true], ['is_active' => false]);

        return back()->with('success', 'Lokasi dinonaktifkan.');
    }

    public function qrToken(Request $request, WorkLocation $location, LocationProofTokens $tokens): JsonResponse
    {
        $this->authorize('view', $location);

        abort_unless($request->user()->can('org.manage'), 403);

        $token = $tokens->generate($location);

        return response()->json([
            'location' => $location->only(['id', 'name']),
            'token' => $token['token'],
            'expires_at' => $token['expires_at'],
        ]);
    }

    private function validated(Request $request, ?WorkLocation $location = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:25', 'max:1000'],
            'mode' => ['required', Rule::in(['gps_only', 'gps_and_qr', 'gps_qr_and_wifi'])],
            'wifi_ssid' => ['nullable', 'string', 'max:120'],
            'wifi_bssid' => ['nullable', 'string', 'max:64'],
            'is_active' => ['boolean'],
        ]);

        return [
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'radius_m' => $data['radius_m'],
            'mode' => $data['mode'],
            'wifi_ssid' => $data['wifi_ssid'] ?? null,
            'wifi_bssid' => $data['wifi_bssid'] ?? null,
            'is_active' => $data['is_active'] ?? $location?->is_active ?? true,
        ];
    }
}
