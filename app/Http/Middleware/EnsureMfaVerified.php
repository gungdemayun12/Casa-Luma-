<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMfaVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->needsMfa()) {
            return $next($request);
        }

        if (! $user->hasMfaEnabled()) {
            return redirect()->route('mfa.setup');
        }

        if (! $request->session()->get('mfa_verified', false)) {
            return redirect()->route('mfa.challenge');
        }

        return $next($request);
    }
}
