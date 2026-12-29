<?php

namespace App\Models\Inventory;

enum StockTransactionType: string
{
    case Receive = 'receive';
    case Issue = 'issue';
    case Adjust = 'adjust';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';

    public function label(): string
    {
        return match ($this) {
            self::Receive => 'Received',
            self::Issue => 'Issued',
            self::Adjust => 'Adjusted',
            self::TransferOut => 'Transfer sent',
            self::TransferIn => 'Transfer received',
        };
    }
}
