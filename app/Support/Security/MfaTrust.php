<?php

namespace App\Support\Security;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class MfaTrust
{
    public const COOKIE = 'hadir_mfa_trusted';

    public const DAYS = 30;

    public static function issue(User $user): SymfonyCookie
    {
        $payload = json_encode([
            'uid' => $user->id,
            'pwh' => hash('sha256', (string) $user->password),
            'exp' => now('UTC')->addDays(self::DAYS)->getTimestamp(),
        ], JSON_UNESCAPED_SLASHES);

        return Cookie::make(
            name: self::COOKIE,
            value: $payload,
            minutes: self::DAYS * 24 * 60,
            path: '/',
            domain: null,
            secure: null,
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    public static function forget(): SymfonyCookie
    {
        return Cookie::forget(self::COOKIE);
    }

    public static function isValid(Request $request, User $user): bool
    {
        if (! $user->hasMfaEnabled()) {
            return false;
        }

        $raw = $request->cookie(self::COOKIE);
        if (! is_string($raw) || $raw === '') {
            return false;
        }

        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return false;
        }

        $uid = (int) ($data['uid'] ?? 0);
        $pwh = (string) ($data['pwh'] ?? '');
        $exp = (int) ($data['exp'] ?? 0);

        if ($uid !== $user->id || $exp <= now('UTC')->getTimestamp()) {
            return false;
        }

        return hash_equals(hash('sha256', (string) $user->password), $pwh);
    }
}
