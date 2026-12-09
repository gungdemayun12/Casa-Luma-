<?php

namespace Tests\Feature\Auth;

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class RememberMeTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public function test_employee_login_with_remember_stores_remembered_session_and_recaller_cookie(): void
    {
        $response = $this->post('/login', [
            'email' => $this->employeeUser->email,
            'password' => 'Password123!',
            'remember' => true,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($this->employeeUser);
        $this->assertTrue(session('remembered'));
        $response->assertCookie(Auth::guard('web')->getRecallerName());
    }

    public function test_privileged_login_ignores_remember_flag(): void
    {
        $response = $this->post('/login', [
            'email' => $this->hrUser->email,
            'password' => 'Password123!',
            'remember' => true,
        ]);

        $this->assertAuthenticatedAs($this->hrUser);
        $this->assertFalse(session('remembered'));
        $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }

    public function test_remember_cookie_reauthenticates_after_the_session_is_gone(): void
    {
        $response = $this->post('/login', [
            'email' => $this->employeeUser->email,
            'password' => 'Password123!',
            'remember' => true,
        ]);

        $recallerName = Auth::guard('web')->getRecallerName();
        $recaller = CookieValuePrefix::remove(
            Crypt::decrypt($response->getCookie($recallerName, false)->getValue(), false)
        );

        Auth::guard('web')->forgetUser();
        $this->flushSession();

        $this->withCookie($recallerName, $recaller)
            ->get('/settings/profile')
            ->assertOk();

        $this->assertAuthenticatedAs($this->employeeUser);
        $this->assertTrue(session('remembered'));
    }

    public function test_remembered_session_survives_the_idle_timeout(): void
    {
        $this->actingAs($this->employeeUser)
            ->withSession([
                'remembered' => true,
                'last_activity_at' => now()->subHours(20)->timestamp,
                'login_at' => now()->subHours(20)->timestamp,
            ])
            ->get('/settings/profile')
            ->assertOk();

        $this->assertAuthenticatedAs($this->employeeUser);
    }

    public function test_session_without_remember_still_expires_after_idle_timeout(): void
    {
        $this->actingAs($this->employeeUser)
            ->withSession([
                'last_activity_at' => now()->subHours(20)->timestamp,
                'login_at' => now()->subHours(20)->timestamp,
            ])
            ->get('/settings/profile')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
