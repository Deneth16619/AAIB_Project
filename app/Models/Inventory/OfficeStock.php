<?php

namespace App\Models\Inventory;

use App\Models\AuditLog;
use App\Models\Office;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Change quantities only with move() and adjustTo(). They lock the row and write the history. */
class OfficeStock extends Model
{
    protected $table = 'office_stock';

    protected $fillable = ['office_id', 'inventory_item_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /** Adds stock (positive quantity) or removes it (negative quantity). */
    public static function move(
        Office $office, InventoryItem $item, StockTransactionType $type, int $quantity,
        User $user, ?string $note = null, ?Model $reference = null,
    ): StockTransaction {
        return self::change($office, $item, $type, fn () => $quantity, $user, $note, $reference);
    }

    /** Corrects stock to the quantity that was actually counted. */
    public static function adjustTo(Office $office, InventoryItem $item, int $counted, User $user, string $reason): StockTransaction
    {
        return self::change($office, $item, StockTransactionType::Adjust, fn (int $current) => $counted - $current, $user, $reason);
    }

    private static function change(
        Office $office, InventoryItem $item, StockTransactionType $type, Closure $quantityFor,
        User $user, ?string $note, ?Model $reference = null,
    ): StockTransaction {
        return DB::transaction(function () use ($office, $item, $type, $quantityFor, $user, $note, $reference) {
            $key = ['office_id' => $office->id, 'inventory_item_id' => $item->id];

            // Make sure the row exists, then lock it so two changes cannot run at once.
            self::query()->insertOrIgnore($key + ['quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $stock = self::where($key)->lockForUpdate()->sole();

            $before = $stock->quantity;
            $quantity = $quantityFor($before);
            $after = $before + $quantity;

            if ($quantity === 0) {
                throw ValidationException::withMessages(['quantity' => "{$item->name} is already at $before {$item->unit}."]);
            }

            if ($after < 0) {
                throw ValidationException::withMessages(['quantity' => "Only $before {$item->unit} of {$item->name} in stock at {$office->name}."]);
            }

            $stock->update(['quantity' => $after]);

            $transaction = StockTransaction::create($key + [
                'user_id' => $user->id,
                'type' => $type,
                'quantity' => $quantity,
                'balance_after' => $after,
                'note' => $note,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
            ]);

            AuditLog::record("stock.{$type->value}", $stock, ['quantity' => $before], ['quantity' => $after, 'note' => $note]);

            return $transaction;
        });
    }
}
