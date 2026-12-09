<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use App\Support\Security\MfaTrust;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();
        $request->session()->forget(['mfa_setup_secret', 'recovery_codes', 'auth.password_confirmed_at']);
        $request->session()->put('login_at', now('UTC')->getTimestamp());
        $request->session()->put('last_activity_at', now('UTC')->getTimestamp());
        $user = $request->user();
        $mfaSatisfied = ! $user->needsMfa() || MfaTrust::isValid($request, $user);
        $request->session()->put('mfa_verified', $mfaSatisfied);
        $request->session()->put('remembered', $request->boolean('remember') && ! $user->isPrivileged());

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user) {
            AuditLog::record('auth.logout', $user, [], ['email' => $user->email], $user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
