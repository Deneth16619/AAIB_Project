<?php

namespace App\Services\Ticketing;

use App\Contracts\Ticketing\StockItem;
use App\Contracts\Ticketing\StockService;
use App\Models\User;
use LogicException;

/** Used until Member 02 binds a real StockService: items can be looked up, but nothing can be issued. */
class ReadOnlyStock implements StockService
{
    private readonly SharedTable $table;

    public function __construct()
    {
        $this->table = new SharedTable('items');
    }

    public function canTransact(): bool
    {
        return false;
    }

    public function find(int $itemId): ?StockItem
    {
        if (! $this->table->exists()) {
            return null;
        }
        $rows = $this->table->rows($this->table->query()->where($this->table->column('id'), $itemId));

        return $rows === [] ? null : new StockItem(...$rows[0]);
    }

    public function search(string $term, int $limit = 15): array
    {
        if (! $this->table->exists()) {
            return [];
        }

        return array_map(
            fn (array $row) => new StockItem(...$row),
            $this->table->rows($this->table->search($term, ['code', 'name'], $limit)),
        );
    }

    public function issue(int $itemId, int $quantity, string $reference, User $by): string
    {
        throw new LogicException('No stock transaction service is connected.');
    }

    public function returnStock(int $itemId, int $quantity, string $reference, User $by): string
    {
        throw new LogicException('No stock transaction service is connected.');
    }
}
