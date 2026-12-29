<?php

namespace App\Enums\Ticketing;

enum PartStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Issued = 'issued';
    case Returned = 'returned';

    public function label(): string
    {
        return $this->name;
    }
}
