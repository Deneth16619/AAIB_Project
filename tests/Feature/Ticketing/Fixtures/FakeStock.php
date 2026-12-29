<?php

namespace Tests\Feature\Ticketing\Fixtures;

use App\Models\User;
use App\Services\Ticketing\ReadOnlyStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Example of what Member 02 has to bind to StockService. */
class FakeStock extends ReadOnlyStock
{
    public function canTransact(): bool
    {
        return true;
    }

    public function issue(int $itemId, int $quantity, string $reference, User $by): string
    {
        $changed = DB::table('inventory_items')->where('id', $itemId)->where('quantity', '>=', $quantity)->decrement('quantity', $quantity);
        if (! $changed) {
            throw ValidationException::withMessages(['part' => 'Not enough stock.']);
        }

        return "OUT-$itemId-$quantity";
    }

    public function returnStock(int $itemId, int $quantity, string $reference, User $by): string
    {
        DB::table('inventory_items')->where('id', $itemId)->increment('quantity', $quantity);

        return "IN-$itemId-$quantity";
    }
}
