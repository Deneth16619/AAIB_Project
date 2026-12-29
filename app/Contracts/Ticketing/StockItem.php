<?php

namespace App\Contracts\Ticketing;

final readonly class StockItem
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $code = null,
        public ?string $unit = null,
        public float $unitCost = 0,
        public ?float $available = null,
    ) {}

    public function label(): string
    {
        return trim("{$this->code} {$this->name}");
    }
}
