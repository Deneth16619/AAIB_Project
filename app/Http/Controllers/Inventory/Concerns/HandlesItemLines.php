<?php

namespace App\Http\Controllers\Inventory\Concerns;

use App\Models\Inventory\InventoryItem;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** For forms that list several items with a quantity each. */
trait HandlesItemLines
{
    /** Drops empty rows, then validates the rest together with the other rules. */
    protected function validateWithLines(Request $request, array $rules, array $attributes = []): array
    {
        $lines = collect($request->input('items'))
            ->filter(fn ($line) => is_array($line) && (filled($line['inventory_item_id'] ?? null) || filled($line['quantity'] ?? null)))
            ->values()->all();
        $request->merge(['items' => $lines]);

        return $request->validate($rules + [
            'items' => ['required', 'array', 'max:50'],
            'items.*.inventory_item_id' => [
                'bail', 'required', 'integer', 'distinct', Rule::exists('inventory_items', 'id')->where('is_active', true),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ], [
            'items.required' => 'Add at least one item.',
            'items.*.inventory_item_id.distinct' => 'The same item is listed twice.',
        ], $attributes + [
            'items.*.inventory_item_id' => 'item',
            'items.*.quantity' => 'quantity',
        ]);
    }

    protected function itemOptions(Collection $items): Collection
    {
        return $items->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (InventoryItem $item) => [$item->id => "{$item->name} ({$item->code})"]);
    }

    protected function activeItemOptions(): Collection
    {
        return $this->itemOptions(InventoryItem::where('is_active', true)->get());
    }
}
