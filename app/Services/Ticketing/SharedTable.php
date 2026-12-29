<?php

namespace App\Services\Ticketing;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reads one of Member 02's tables through the column names in config/ticketing.php. */
class SharedTable
{
    /** @var array<string, string>|null our name => real column, only those that exist */
    private ?array $columns = null;

    public function __construct(private readonly string $key) {}

    public function exists(): bool
    {
        return isset($this->columns()['id'], $this->columns()['name']);
    }

    public function query(): Builder
    {
        return DB::table($this->name());
    }

    public function column(string $name): ?string
    {
        return $this->columns()[$name] ?? null;
    }

    /** @return list<array<string, mixed>> rows with our names as keys; empty values are left out */
    public function rows(Builder $query): array
    {
        return $query->get()->map(function (object $row) {
            $mapped = array_map(fn (string $column) => $row->{$column}, $this->columns());

            return array_filter($mapped, fn ($value) => $value !== null);
        })->all();
    }

    public function search(string $term, array $in, int $limit): Builder
    {
        $like = "%$term%";

        return $this->query()
            ->where(function (Builder $q) use ($in, $like) {
                foreach (array_filter(array_map($this->column(...), $in)) as $column) {
                    $q->orWhereLike($column, $like);
                }
            })
            ->orderBy($this->column('name'))
            ->limit($limit);
    }

    private function columns(): array
    {
        return $this->columns ??= array_intersect(
            config("ticketing.{$this->key}.columns"),
            Schema::hasTable($this->name()) ? Schema::getColumnListing($this->name()) : [],
        );
    }

    private function name(): string
    {
        return config("ticketing.{$this->key}.table");
    }
}
