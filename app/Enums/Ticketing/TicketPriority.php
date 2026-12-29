<?php

namespace App\Enums\Ticketing;

enum TicketPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return $this->name;
    }

    public function icon(): string
    {
        return match ($this) {
            self::Low => 'chevron-down',
            self::Medium => 'minus',
            self::High => 'chevron-up',
            self::Critical => 'flame',
        };
    }
}
