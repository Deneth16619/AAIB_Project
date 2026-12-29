<?php

namespace App\Http\Controllers\Inventory\Concerns;

use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

trait LimitsToOffice
{
    /** Users work with their own office, unless their role has stock.all_offices. */
    protected function officesFor(User $user): Collection
    {
        return Office::query()
            ->unless($user->can('stock.all_offices'), fn ($query) => $query->whereKey($user->office_id))
            ->orderBy('name')->get();
    }
}
