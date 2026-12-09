<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(12)->max(128));

        RateLimiter::for('login', function (Request $request) {
            $email = (string) $request->input('email');

            return [
                Limit::perMinute(5)->by(strtolower($email).'|'.$request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        RateLimiter::for('punch', function (Request $request) {
            $user = $request->user();

            return [
                Limit::perMinute(12)->by('employee:'.($user?->employee?->id ?? 0)),
                Limit::perMinute(20)->by('device:'.hash('sha256', (string) $request->input('device_token'))),
            ];
        });

        RateLimiter::for('qr-token', function (Request $request) {
            return Limit::perMinute(30)->by('qr:'.$request->route('location'));
        });

        RateLimiter::for('exports', function (Request $request) {
            return Limit::perHour(5)->by('export:'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('reads', function (Request $request) {
            return Limit::perMinute(120)->by('read:'.($request->user()?->id ?? $request->ip()));
        });
    }
}
