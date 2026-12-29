<?php

namespace App\Contracts\Ticketing;

use App\Models\User;

/**
 * Member 02's stock transactions. This module never writes to inventory_items itself.
 *
 * To connect it, Member 02 implements this interface and binds it in a service provider:
 *     $this->app->bind(StockService::class, InventoryStockService::class);
 *
 * issue() and returnStock() run inside this module's database transaction. Throw an exception
 * to refuse, for example when stock is too low, and everything is rolled back together.
 */
interface StockService
{
    /** False while no transaction service exists. Issuing is then blocked. */
    public function canTransact(): bool;

    public function find(int $itemId): ?StockItem;

    /** @return list<StockItem> */
    public function search(string $term, int $limit = 15): array;

    /** @return string reference of the stock transaction */
    public function issue(int $itemId, int $quantity, string $reference, User $by): string;

    /** @return string reference of the stock transaction */
    public function returnStock(int $itemId, int $quantity, string $reference, User $by): string;
}
