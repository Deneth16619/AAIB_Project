<?php

namespace App\Services\Ticketing;

use App\Contracts\Ticketing\Asset;
use App\Contracts\Ticketing\AssetRegister;
use App\Models\User;

class TableAssetRegister implements AssetRegister
{
    private readonly SharedTable $table;

    public function __construct()
    {
        $this->table = new SharedTable('assets');
    }

    public function isConnected(): bool
    {
        return $this->table->exists();
    }

    public function find(int $id): ?Asset
    {
        return $this->findMany([$id])[$id] ?? null;
    }

    public function findMany(array $ids): array
    {
        $ids = array_unique(array_filter($ids));
        if ($ids === [] || ! $this->isConnected()) {
            return [];
        }

        return collect($this->table->rows($this->table->query()->whereIn($this->table->column('id'), $ids)))
            ->map(fn (array $row) => new Asset(...$row))
            ->keyBy('id')
            ->all();
    }

    public function search(string $term, ?int $officeId, int $limit = 15): array
    {
        if (! $this->isConnected()) {
            return [];
        }
        $query = $this->table->search($term, ['tag', 'name', 'serial'], $limit);
        if ($officeId !== null && $this->table->column('officeId')) {
            $query->where($this->table->column('officeId'), $officeId);
        }

        return array_map(fn (array $row) => new Asset(...$row), $this->table->rows($query));
    }

    public function updateCondition(int $id, string $condition, User $by, string $reference): void
    {
        if ($this->isConnected() && $this->table->column('condition')) {
            $this->table->query()->where($this->table->column('id'), $id)
                ->update([$this->table->column('condition') => $condition]);
        }
    }
}
