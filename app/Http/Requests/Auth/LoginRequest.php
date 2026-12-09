<?php

namespace App\Http\Requests\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $email = Str::lower($this->string('email')->toString());
        $user = User::query()->where('email', $email)->first();

        if ($user?->locked_until && $user->locked_until->isFuture()) {
            throw ValidationException::withMessages([
                'email' => 'Akun dikunci sementara. Coba lagi dalam '.$user->locked_until->diffInMinutes(now()).' menit.',
            ]);
        }

        if ($user && ! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => 'Akun Anda tidak aktif. Hubungi HR untuk mengaktifkan kembali.',
            ]);
        }

        $remember = $this->boolean('remember') && ! ($user?->isPrivileged() ?? false);

        if (! Auth::attempt($this->only('email', 'password'), $remember)) {
            $this->registerFailure($user, $email);

            throw ValidationException::withMessages([
                'email' => 'Email atau kata sandi salah.',
            ]);
        }

        $user = Auth::user();
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now('UTC'),
        ])->save();

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->ipKey());

        AuditLog::record('auth.login', $user, [], ['email' => $user->email], $user);
    }

    private function registerFailure(?User $user, string $email): void
    {
        RateLimiter::hit($this->throttleKey());
        RateLimiter::hit($this->ipKey());

        if ($user) {
            $attempts = (int) $user->failed_login_attempts + 1;
            $user->forceFill([
                'failed_login_attempts' => $attempts,
                'locked_until' => $attempts >= 10 ? now('UTC')->addMinutes(15) : null,
            ])->save();
        }

        AuditLog::record('auth.login_failed', null, [], ['email' => $email]);
    }

    public function ensureIsNotRateLimited(): void
    {
        $keys = [
            [$this->throttleKey(), 5],
            [$this->ipKey(), 20],
        ];

        foreach ($keys as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                event(new Lockout($this));
                $seconds = RateLimiter::availableIn($key);

                throw ValidationException::withMessages([
                    'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam '.ceil($seconds / 60).' menit.',
                ]);
            }
        }
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }

    public function ipKey(): string
    {
        return 'login-ip|'.$this->ip();
    }
}
