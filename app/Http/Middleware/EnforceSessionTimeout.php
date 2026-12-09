<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        // A login that used "Simpan sesi di perangkat ini" is allowed to outlive
        // the normal idle window. Laravel re-authenticates the user from the
        // remember cookie after the session expires; persist that fact so the
        // timeout below never clears the remember token with Auth::logout().
        if (Auth::guard('web')->viaRemember()) {
            $request->session()->put('remembered', true);
        }

        $remembered = (bool) $request->session()->get('remembered', false) && ! $user->isPrivileged();

        $now = now('UTC')->getTimestamp();
        $idleLimit = ($user->isPrivileged() ? 30 : 480) * 60;
        $lastActivity = (int) $request->session()->get('last_activity_at', $now);
        $loginAt = (int) $request->session()->get('login_at', $now);
        $absoluteLimit = 12 * 3600;

        $expired = ! $remembered && (
            ($now - $lastActivity) > $idleLimit
            || ($user->isPrivileged() && ($now - $loginAt) > $absoluteLimit)
        );

        if ($expired) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sesi berakhir karena tidak aktif.'], 401);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.',
            ]);
        }

        $request->session()->put('last_activity_at', $now);
        $request->session()->put('login_at', $loginAt);

        return $next($request);
    }
}
