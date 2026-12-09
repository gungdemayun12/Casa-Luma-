<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\Access\RoleGuard;
use App\Support\Time\CompanyTime;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $user?->loadMissing('employee.department', 'employee.position', 'employee.workLocation');

        // One source of truth: the shared map is the same list the server
        // authorizes against, including the seeded-role guard.
        $permissions = $user ? RoleGuard::effectivePermissions($user) : [];
        $can = [];
        foreach ($permissions as $permission) {
            $can[$permission] = true;
        }

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'company' => fn () => Company::current()?->only(['id', 'name', 'timezone']),
            'timezone' => CompanyTime::timezone(),
            'serverTime' => now('UTC')->toIso8601String(),
            'auth' => [
                'user' => $user ? array_merge($user->only([
                    'id', 'name', 'email', 'is_active', 'email_verified_at', 'mfa_confirmed_at',
                ]), [
                    'roles' => $user->getRoleNames()->values()->all(),
                    'role' => $user->primaryRole(),
                    'permissions' => $permissions,
                    'employee' => $user->employee?->only([
                        'id', 'employee_code', 'name', 'department_id', 'position_id',
                        'work_location_id', 'manager_id', 'status',
                    ]),
                    'employee_detail' => $user->employee ? [
                        'department' => $user->employee->department?->only(['id', 'name']),
                        'position' => $user->employee->position?->only(['id', 'name']),
                        'work_location' => $user->employee->workLocation?->only(['id', 'name']),
                    ] : null,
                ]) : null,
            ],
            'can' => $can,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'recovery_codes' => fn () => $request->session()->get('recovery_codes'),
            ],
            'notifications' => fn () => $user ? $user->unreadNotifications()->limit(8)->get()->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? 'Notifikasi',
                'message' => $n->data['message'] ?? '',
                'url' => $n->data['url'] ?? null,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all() : [],
            'unreadNotifications' => fn () => $user ? $user->unreadNotifications()->count() : 0,
        ]);
    }
}
