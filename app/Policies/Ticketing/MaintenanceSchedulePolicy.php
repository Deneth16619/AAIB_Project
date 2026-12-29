<?php

namespace App\Policies\Ticketing;

use App\Models\Ticketing\MaintenanceSchedule;
use App\Models\User;

class MaintenanceSchedulePolicy
{
    public function create(User $user): bool
    {
        return $user->hasPermission('maintenance.assign');
    }

    public function update(User $user, MaintenanceSchedule $schedule): bool
    {
        return $user->hasPermission('maintenance.assign')
            && ($user->hasPermission('maintenance.view_all') || ($user->office_id && $schedule->office_id === $user->office_id));
    }

    /** Open the maintenance record for the current due date. */
    public function start(User $user, MaintenanceSchedule $schedule): bool
    {
        return $schedule->is_active
            && ($this->update($user, $schedule)
                || ($user->hasPermission('maintenance.manage') && $schedule->technician_id === $user->id));
    }
}
