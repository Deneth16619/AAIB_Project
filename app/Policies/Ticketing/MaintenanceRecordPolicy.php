<?php

namespace App\Policies\Ticketing;

use App\Models\Ticketing\MaintenanceRecord;
use App\Models\User;

class MaintenanceRecordPolicy
{
    public function create(User $user): bool
    {
        return $user->hasPermission('maintenance.manage') || $user->hasPermission('maintenance.assign');
    }

    /** Must match MaintenanceRecord::scopeVisibleTo(). */
    public function view(User $user, MaintenanceRecord $record): bool
    {
        return $user->hasPermission('maintenance.view_all')
            || in_array($user->id, [$record->requested_by, $record->technician_id], true)
            || $this->ownOffice($user, $record);
    }

    public function direct(User $user, MaintenanceRecord $record): bool
    {
        return $user->hasPermission('maintenance.assign')
            && ($user->hasPermission('maintenance.view_all') || $this->ownOffice($user, $record));
    }

    public function assign(User $user, MaintenanceRecord $record): bool
    {
        return $record->status->isOpen() && $this->direct($user, $record);
    }

    public function work(User $user, MaintenanceRecord $record): bool
    {
        return $record->status->isOpen()
            && ($this->direct($user, $record)
                || ($user->hasPermission('maintenance.manage') && $record->technician_id === $user->id));
    }

    public function approveParts(User $user, MaintenanceRecord $record): bool
    {
        return $record->status->isOpen() && $user->hasPermission('maintenance_parts.approve') && $this->view($user, $record);
    }

    private function ownOffice(User $user, MaintenanceRecord $record): bool
    {
        return $user->hasPermission('maintenance.assign') && $user->office_id && $record->office_id === $user->office_id;
    }
}
