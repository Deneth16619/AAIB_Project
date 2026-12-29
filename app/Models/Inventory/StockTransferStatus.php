<?php

namespace App\Models\Inventory;

enum StockTransferStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Not sent yet',
            self::Sent => 'Sent, waiting for receipt',
            self::Received => 'Received',
            self::Cancelled => 'Cancelled',
        };
    }
}
