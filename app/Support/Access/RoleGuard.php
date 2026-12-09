<?php

namespace App\Support\Access;

use App\Models\User;

/**
 * The seeded role matrix grants administration permissions to roles that must
 * not act on them:
 *
 * - `hr_admin` receives every permission except a small blocklist, so it would
 *   otherwise hold `audit.view`, `settings.manage` and `role.manage` and could
 *   open the admin settings screen by direct URL.
 * - `auditor` inherits `report.view`, which also feeds `report.payroll`
 *   datasets; auditing payroll figures is read-only and must not mutate data.
 *
 * These guards are defensive and apply only to the seeded role names; custom
 * roles keep exactly the permissions an administrator assigned to them.
 */
final class RoleGuard
{
    /**
     * Administration permissions a seeded HR role must never exercise.
     *
     * @var array<int, string>
     */
    public const HR_BLOCKED = ['audit.view', 'settings.manage', 'role.manage'];

    /**
     * Permissions a seeded auditor must never exercise.
     *
     * @var array<int, string>
     */
    public const AUDITOR_BLOCKED = ['device.view', 'device.revoke', 'selfie.view', 'attendance.view.self'];

    public static function permits(User $user, string $permission): bool
    {
        if (! $user->can($permission)) {
            return false;
        }

        return ! in_array($permission, self::blockedFor($user), true);
    }

    /**
     * The effective permission list for one user: granted permissions minus the
     * ones their seeded role must never exercise.
     *
     * Both the server checks and the Inertia `can` map use this, so a menu can
     * never appear for an ability the server would refuse.
     *
     * @return array<int, string>
     */
    public static function effectivePermissions(User $user): array
    {
        $blocked = self::blockedFor($user);

        return $user->getAllPermissions()
            ->pluck('name')
            ->reject(fn (string $permission) => in_array($permission, $blocked, true))
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function blockedFor(User $user): array
    {
        if ($user->hasRole('hr_admin')) {
            return self::HR_BLOCKED;
        }

        if ($user->hasRole('auditor')) {
            return self::AUDITOR_BLOCKED;
        }

        return [];
    }
}
