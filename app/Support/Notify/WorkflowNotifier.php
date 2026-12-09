<?php

namespace App\Support\Notify;

use App\Models\Employee;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use Illuminate\Support\Facades\Notification;

class WorkflowNotifier
{
    public function employee(Employee $employee, string $title, string $message, ?string $url = null, string $kind = 'workflow'): void
    {
        $employee->loadMissing('user');

        if ($employee->user?->is_active) {
            $employee->user->notify(new WorkflowNotification($title, $message, $url, $kind));
        }
    }

    public function approvers(Employee $employee, string $title, string $message, ?string $url = null, string $kind = 'approval'): void
    {
        $employee->loadMissing('manager.user');

        $recipients = collect();

        if ($employee->manager?->user?->is_active) {
            $recipients->push($employee->manager->user);
        }

        if ($recipients->isEmpty()) {
            $recipients = User::query()
                ->role(['hr_admin', 'super_admin'])
                ->where('is_active', true)
                ->get();
        }

        $recipients = $recipients->reject(fn (User $user) => $user->id === auth()->id());

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new WorkflowNotification($title, $message, $url, $kind));
        }
    }
}
