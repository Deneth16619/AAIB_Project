<?php

namespace App\Models\Inventory;

enum StockRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Issued = 'issued';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for approval',
            self::Approved => 'Approved, ready to issue',
            self::Rejected => 'Rejected',
            self::Issued => 'Issued',
        };
    }
}
