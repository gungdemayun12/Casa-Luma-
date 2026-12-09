<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Security\MfaTrust;
use App\Support\Security\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class MfaController extends Controller
{
    public function __construct(private readonly Totp $totp) {}

    public function setup(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->needsMfa() || $user->hasMfaEnabled()) {
            return redirect()->route('dashboard');
        }

        $secret = $request->session()->get('mfa_setup_secret');
        if (! $secret) {
            $secret = $this->totp->generateSecret();
            $request->session()->put('mfa_setup_secret', $secret);
        }

        return Inertia::render('auth/mfa-setup', [
            'secret' => $secret,
            'otpauth' => $this->totp->uri($secret, $user->email),
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);

        $user = $request->user();

        // Enrollment must never replace an already confirmed second factor.
        if ($user->hasMfaEnabled()) {
            return redirect()->route('mfa.challenge');
        }

        if (! $user->needsMfa()) {
            return redirect()->route('dashboard');
        }

        $secret = $request->session()->get('mfa_setup_secret');

        if (! $secret || ! $this->totp->verify($request->string('code')->toString(), $secret)) {
            return back()->withErrors(['code' => 'Kode autentikator tidak valid. Periksa jam perangkat Anda.']);
        }

        $codes = $this->totp->generateRecoveryCodes();
        $user->update([
            'mfa_secret' => $secret,
            'mfa_confirmed_at' => now('UTC'),
            'mfa_recovery_codes' => array_map(fn (string $code) => Hash::make($code), $codes),
        ]);

        $request->session()->forget('mfa_setup_secret');
        $request->session()->put('mfa_verified', true);
        $request->session()->regenerate();
        Cookie::queue(MfaTrust::issue($user));

        AuditLog::record('auth.mfa_enabled', $user, [], ['email' => $user->email], $user);

        return redirect()->route('dashboard')->with('recovery_codes', $codes);
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->needsMfa()) {
            return redirect()->route('dashboard');
        }

        if (! $user->hasMfaEnabled()) {
            return redirect()->route('mfa.setup');
        }

        if ($request->session()->get('mfa_verified', false)) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        return Inertia::render('auth/mfa-challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);

        $user = $request->user();
        if (! $user->hasMfaEnabled()) {
            return redirect()->route('mfa.setup');
        }

        $code = strtoupper(preg_replace('/\s+/', '', $request->string('code')->toString()));
        $valid = $this->totp->verify($code, (string) $user->mfa_secret);

        if (! $valid) {
            $recovery = $user->mfa_recovery_codes ?? [];
            foreach ($recovery as $index => $hash) {
                if (Hash::check($code, $hash)) {
                    unset($recovery[$index]);
                    $user->update(['mfa_recovery_codes' => array_values($recovery)]);
                    $valid = true;
                    AuditLog::record('auth.mfa_recovery_used', $user, [], [], $user);
                    break;
                }
            }
        }

        if (! $valid) {
            AuditLog::record('auth.mfa_failed', $user, [], [], $user);

            return back()->withErrors(['code' => 'Kode autentikator tidak valid.']);
        }

        $request->session()->put('mfa_verified', true);
        $request->session()->regenerate();
        Cookie::queue(MfaTrust::issue($user));

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
