<?php

namespace App\Enums\Ticketing;

enum TicketStatus: string
{
    case Submitted = 'submitted';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Pending = 'pending';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Reopened = 'reopened';
    case Rejected = 'rejected';

    /** Statuses in which nobody is expected to work on the ticket. */
    public const FINISHED = [self::Resolved, self::Closed, self::Rejected];

    public function label(): string
    {
        return $this === self::InProgress ? 'In progress' : $this->name;
    }

    /** Wording of the button that moves a ticket to this status. */
    public function action(): string
    {
        return match ($this) {
            self::InProgress => 'Start work',
            self::Pending => 'Put on hold',
            self::Resolved => 'Resolve',
            self::Closed => 'Close ticket',
            self::Reopened => 'Reopen',
            self::Rejected => 'Reject',
            default => $this->label(),
        };
    }

    public function isFinished(): bool
    {
        return in_array($this, self::FINISHED, true);
    }
}
