<?php

namespace App\Policies;

use App\Models\ShiftSwap;
use App\Models\User;
use App\Support\Access\DataScope;

class ShiftSwapPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('shift_swap.view');
    }

    public function view(User $user, ShiftSwap $swap): bool
    {
        if (! $user->can('shift_swap.view') || ! $this->sameCompany($swap, $user)) {
            return false;
        }

        return DataScope::canSeeEmployee($user, $swap->requester)
            || DataScope::canSeeEmployee($user, $swap->partner);
    }

    public function create(User $user): bool
    {
        return $user->can('shift_swap.request');
    }

    public function acceptAsPartner(User $user, ShiftSwap $swap): bool
    {
        return $swap->status === 'pending_partner'
            && $this->sameCompany($swap, $user)
            && (int) $swap->partner_id === (int) $user->employee?->id;
    }

    /**
     * Approving a swap rewrites both published schedules, which is exactly the
     * authority schedule.publish represents. Approval therefore requires the
     * swap approval permission AND the publication permission, and must act on
     * two schedules inside one company (both sides checked explicitly).
     */
    public function approve(User $user, ShiftSwap $swap): bool
    {
        if (! $user->can('shift_swap.approve') || ! $user->can('schedule.publish')) {
            return false;
        }

        if (in_array($user->employee?->id, [$swap->requester_id, $swap->partner_id], true)) {
            return false;
        }

        if (! $this->sameCompany($swap, $user)) {
            return false;
        }

        return DataScope::canSeeEmployee($user, $swap->requester)
            || DataScope::canSeeEmployee($user, $swap->partner);
    }

    public function reject(User $user, ShiftSwap $swap): bool
    {
        // Only still-undecided swaps can be rejected. An approved swap already
        // exchanged both schedules and needs a dedicated reversal flow.
        if (! in_array($swap->status, ['pending_partner', 'pending_approval'], true)) {
            return false;
        }

        return $this->approve($user, $swap);
    }

    public function cancel(User $user, ShiftSwap $swap): bool
    {
        return in_array($swap->status, ['pending_partner', 'pending_approval'], true)
            && (int) $swap->requester_id === (int) $user->employee?->id;
    }

    /**
     * Every party and both schedules must belong to the actor's company.
     */
    private function sameCompany(ShiftSwap $swap, User $user): bool
    {
        if ($user->company_id === null) {
            return false;
        }

        $requester = $swap->requester;
        $partner = $swap->partner;
        $requesterSchedule = $swap->requesterSchedule;
        $partnerSchedule = $swap->partnerSchedule;

        if ($requester === null || $partner === null || $requesterSchedule === null || $partnerSchedule === null) {
            return false;
        }

        return DataScope::sameCompany($user, $requester)
            && DataScope::sameCompany($user, $partner)
            && (int) $requesterSchedule->company_id === (int) $user->company_id
            && (int) $partnerSchedule->company_id === (int) $user->company_id;
    }
}
