<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\Security\MfaTrust;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MfaSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_mfa_blocks_all_account_settings_and_password_confirmation(): void
    {
        $user = User::factory()->create([
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
            'mfa_confirmed_at' => now(),
        ]);
        $this->actingAs($user)->withSession(['mfa_verified' => false]);

        foreach (['/settings', '/settings/profile', '/settings/password', '/settings/appearance', '/confirm-password'] as $url) {
            $this->get($url)->assertRedirect(route('mfa.challenge'));
        }
        $this->patch('/settings/profile', ['name' => 'Changed', 'email' => 'changed@example.com'])
            ->assertRedirect(route('mfa.challenge'));
        $this->put('/settings/password', ['current_password' => 'password', 'password' => 'changed-password', 'password_confirmation' => 'changed-password'])
            ->assertRedirect(route('mfa.challenge'));
        $this->delete('/settings/profile', ['password' => 'password'])->assertRedirect(route('mfa.challenge'));
        $this->post('/confirm-password', ['password' => 'password'])->assertRedirect(route('mfa.challenge'));
        $this->assertNotSame('Changed', $user->fresh()->name);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_required_enrollment_blocks_settings_but_allows_setup_and_logout(): void
    {
        Role::create(['name' => 'hr_admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('hr_admin');
        $this->actingAs($user)->get('/settings/profile')->assertRedirect(route('mfa.setup'));
        $this->get('/mfa/setup')->assertOk();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_existing_factor_cannot_be_replaced_using_stale_enrollment_secret(): void
    {
        $user = User::factory()->create(['mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['mfa_setup_secret' => 'AAAAAAAAAAAAAAAA', 'mfa_verified' => false])
            ->post('/mfa/setup', ['code' => '123456'])->assertRedirect(route('mfa.challenge'));
        $this->assertSame('JBSWY3DPEHPK3PXP', $user->fresh()->mfa_secret);
    }

    public function test_recovery_code_unlocks_settings_and_is_consumed(): void
    {
        $user = User::factory()->create([
            'mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => [Hash::make('ABCDEF1234')],
        ]);
        $this->actingAs($user)->withSession(['mfa_verified' => false])
            ->post('/mfa/challenge', ['code' => 'ABCDEF1234'])->assertSessionHas('mfa_verified', true);
        $this->get('/settings/profile')->assertOk();
        $this->assertSame([], $user->fresh()->mfa_recovery_codes);
        $this->withSession(['mfa_verified' => false])->post('/mfa/challenge', ['code' => 'ABCDEF1234'])
            ->assertSessionHasErrors('code')->assertSessionHas('mfa_verified', false);
    }

    public function test_login_clears_stale_enrollment_and_requires_existing_optional_mfa(): void
    {
        $user = User::factory()->create(['mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_confirmed_at' => now()]);
        $this->withSession(['mfa_setup_secret' => 'STALE', 'mfa_verified' => true, 'auth.password_confirmed_at' => time()])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHas('mfa_verified', false)
            ->assertSessionMissing('mfa_setup_secret')
            ->assertSessionMissing('auth.password_confirmed_at');
        $this->get('/settings/profile')->assertRedirect(route('mfa.challenge'));
    }

    public function test_mfa_attempts_are_rate_limited(): void
    {
        $user = User::factory()->create(['mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_confirmed_at' => now()]);
        $this->actingAs($user);
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->post('/mfa/challenge', ['code' => 'invalid'])->assertSessionHasErrors('code');
        }
        $this->post('/mfa/challenge', ['code' => 'invalid'])->assertStatus(429);
    }

    public function test_mfa_trust_cookie_skips_challenge_for_30_days_until_password_changes(): void
    {
        $user = User::factory()->create([
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => [Hash::make('TRUST12345')],
        ]);

        $challenge = $this->actingAs($user)
            ->withSession(['mfa_verified' => false])
            ->post('/mfa/challenge', ['code' => 'TRUST12345']);

        $challenge->assertSessionHas('mfa_verified', true)
            ->assertCookie(MfaTrust::COOKIE);

        $cookieValue = $challenge->getCookie(MfaTrust::COOKIE, false)?->getValue();
        $this->assertNotNull($cookieValue);

        $this->post('/logout')->assertRedirect('/');

        $this->withUnencryptedCookie(MfaTrust::COOKIE, (string) $cookieValue)
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHas('mfa_verified', true);

        $this->withUnencryptedCookie(MfaTrust::COOKIE, (string) $cookieValue)
            ->get('/settings/profile')
            ->assertOk();

        // Changing password invalidates the 30-day trust cookie.
        $this->actingAs($user)
            ->withSession(['mfa_verified' => true])
            ->put('/settings/password', [
                'current_password' => 'password',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertRedirect();

        $this->post('/logout')->assertRedirect('/');

        $this->withUnencryptedCookie(MfaTrust::COOKIE, (string) $cookieValue)
            ->post('/login', ['email' => $user->email, 'password' => 'NewPassword123!'])
            ->assertSessionHas('mfa_verified', false);
    }
}
