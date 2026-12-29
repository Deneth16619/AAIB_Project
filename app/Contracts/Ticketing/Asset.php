<?php

namespace App\Contracts\Ticketing;

/** An asset as this module sees it, whatever Member 02's columns are called. */
final readonly class Asset
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $tag = null,
        public ?string $serial = null,
        public ?string $condition = null,
        public ?string $status = null,
        public ?int $officeId = null,
        public ?string $warranty = null,
    ) {}

    public function label(): string
    {
        return trim("{$this->tag} {$this->name}");
    }
}
