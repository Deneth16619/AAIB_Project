<?php

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends Model
{
    protected $fillable = [
        'item_category_id', 'code', 'name', 'unit', 'reorder_level', 'description', 'is_active',
    ];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'reorder_level' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    /** Active items at or below their reorder level in this office. Items the office never stocked are left out. */
    public function scopeLowAt(Builder $query, ?int $officeId): void
    {
        $query->where('is_active', true)->whereHas('stock', fn (Builder $stock) => $stock
            ->where('office_id', $officeId)
            ->whereColumn('office_stock.quantity', '<=', 'inventory_items.reorder_level'));
    }

    /** One row per office. */
    public function stock(): HasMany
    {
        return $this->hasMany(OfficeStock::class);
    }
}
