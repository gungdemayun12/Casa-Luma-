<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Access\RoleGuard;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        // The HR role holds every permission by blocklist; the audit trail is a
        // super-admin/auditor control and must not be readable by HR.
        return RoleGuard::permits($user, 'audit.view');
    }

    /**
     * Audit export follows the same permission as reading the trail. The agreed
     * single-company policy is that the auditor role may read AND export audit
     * entries; the auditor role deliberately does not hold report.export or
     * payroll.export, so audit export is the only export it can reach.
     */
    public function export(User $user): bool
    {
        return RoleGuard::permits($user, 'audit.view');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }
}
