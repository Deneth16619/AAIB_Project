<?php

namespace App\Models\Inventory;

enum StockTransactionType: string
{
    case Receive = 'receive';
    case Issue = 'issue';
    case Adjust = 'adjust';

    public function label(): string
    {
        return match ($this) {
            self::Receive => 'Received',
            self::Issue => 'Issued',
            self::Adjust => 'Adjusted',
        };
    }
}
