<?php

namespace App\Http\Controllers\Inventory\Concerns;

use App\Models\Inventory\ItemCategory;
use Illuminate\Support\Collection;

trait PicksCategory
{
    /** Active categories, plus the one the record already has. */
    protected function allowedCategories(?int $currentId): Collection
    {
        return ItemCategory::with('parent')->where('is_active', true)->orWhere('id', $currentId)->get();
    }

    protected function categoryOptions(Collection $categories): Collection
    {
        return $categories->mapWithKeys(fn (ItemCategory $category) => [$category->id => $category->fullName()])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }
}
