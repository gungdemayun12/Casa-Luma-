<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class LocationAddressTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase { refreshDatabase as private refreshIsolatedDatabase; }

    public function refreshDatabase(): void
    {
        if (app()->configurationIsCached() || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Location tests require uncached configuration and in-memory SQLite.');
        }
        $this->refreshIsolatedDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
        Http::preventStrayRequests();
    }

    public function test_requires_authentication_and_manage_permission(): void
    {
        $this->getJson('/locations/reverse-geocode?latitude=0&longitude=0')->assertUnauthorized();
        $this->actingAsVerified($this->employeeUser)->getJson('/locations/reverse-geocode?latitude=0&longitude=0')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_validates_coordinates_before_requesting_provider(): void
    {
        $this->actingAsVerified($this->hrUser)->getJson('/locations/reverse-geocode?latitude=91&longitude=-181')
            ->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
        Http::assertNothingSent();
    }

    public function test_zero_coordinates_and_cached_address(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['display_name' => 'Alamat pengujian'])]);
        $this->actingAsVerified($this->hrUser)->getJson('/locations/reverse-geocode?latitude=0&longitude=0')
            ->assertOk()->assertJsonPath('address', 'Alamat pengujian');
        $this->getJson('/locations/reverse-geocode?latitude=0&longitude=0')->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->header('User-Agent')[0], 'Hadir-WorkLocations'));
    }

    public function test_global_cooldown_blocks_different_coordinates(): void
    {
        Cache::put('nominatim:next-request', microtime(true) + 10, 60);
        $this->actingAsVerified($this->hrUser)->getJson('/locations/reverse-geocode?latitude=1&longitude=2')->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_upstream_failure_is_not_reported_as_success(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([], 503)]);
        $this->actingAsVerified($this->hrUser)->getJson('/locations/reverse-geocode?latitude=1&longitude=2')
            ->assertStatus(502)->assertJsonMissingPath('address');
    }

    public function test_missing_address_is_reported(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['error' => 'Unable to geocode'])]);
        $this->actingAsVerified($this->hrUser)->getJson('/locations/reverse-geocode?latitude=1&longitude=2')->assertNotFound();
    }
}
