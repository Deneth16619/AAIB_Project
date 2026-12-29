<?php

namespace App\Enums\Ticketing;

enum MaintenanceStatus: string
{
    case Requested = 'requested';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public const OPEN = [self::Requested, self::Assigned, self::InProgress];

    public function label(): string
    {
        return $this === self::InProgress ? 'In progress' : $this->name;
    }

    public function isOpen(): bool
    {
        return in_array($this, self::OPEN, true);
    }
}
