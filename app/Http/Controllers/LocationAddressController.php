<?php

namespace App\Http\Controllers;

use App\Models\WorkLocation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class LocationAddressController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('create', WorkLocation::class);
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $coordinates = [
            'lat' => number_format((float) $data['latitude'], 6, '.', ''),
            'lon' => number_format((float) $data['longitude'], 6, '.', ''),
        ];
        $key = 'nominatim:address:'.hash('sha256', implode(',', $coordinates));
        if ($cached = Cache::get($key)) {
            return response()->json($cached);
        }

        // Shared cache and lock serialize upstream calls across all application workers.
        $lock = Cache::lock('nominatim:upstream', 20);
        if (! $lock->get()) {
            return response()->json(['message' => 'Pencarian alamat sedang sibuk. Coba lagi sebentar.'], 429);
        }
        try {
            if (Cache::get('nominatim:next-request', 0) > microtime(true)) {
                return response()->json(['message' => 'Tunggu sebentar sebelum mencari alamat lagi.'], 429);
            }
            Cache::put('nominatim:next-request', microtime(true) + 1.1, 60);
            $response = Http::acceptJson()
                ->withUserAgent('Hadir-WorkLocations/1.0 (+'.config('app.url').')')
                ->connectTimeout(3)->timeout(8)
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    ...$coordinates, 'format' => 'jsonv2', 'zoom' => 18, 'accept-language' => 'id',
                ]);
            if (! $response->successful()) {
                return response()->json(['message' => 'Layanan alamat tidak tersedia. Koordinat tetap dapat digunakan.'], 502);
            }
            $address = $response->json('display_name');
            if (! is_string($address) || trim($address) === '') {
                return response()->json(['message' => 'Alamat tidak ditemukan. Isi alamat secara manual.'], 404);
            }
            $result = ['address' => mb_substr(trim($address), 0, 255), 'source' => 'OpenStreetMap / Nominatim'];
            Cache::put($key, $result, now()->addDays(7));

            return response()->json($result);
        } catch (ConnectionException) {
            return response()->json(['message' => 'Pencarian alamat gagal terhubung. Isi alamat manual atau coba lagi.'], 502);
        } finally {
            $lock->release();
        }
    }
}
