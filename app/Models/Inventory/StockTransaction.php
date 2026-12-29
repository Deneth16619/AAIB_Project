<?php

namespace App\Models\Inventory;

use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Create these only through OfficeStock, so the balance always matches. */
class StockTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'office_id', 'inventory_item_id', 'user_id', 'type', 'quantity',
        'balance_after', 'note', 'reference_type', 'reference_id',
    ];

    protected function casts(): array
    {
        return ['type' => StockTransactionType::class];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
