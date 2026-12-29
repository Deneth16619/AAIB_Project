<?php

namespace App\Http\Controllers\Core\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

trait FiltersByDate
{
    protected function dateRules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** Both days are included. */
    protected function betweenDates(Builder $query, string $column, array $filters): Builder
    {
        return $query
            ->when($filters['from'], fn ($query, $from) => $query->where($column, '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'], fn ($query, $to) => $query->where($column, '<=', Carbon::parse($to)->endOfDay()));
    }
}
