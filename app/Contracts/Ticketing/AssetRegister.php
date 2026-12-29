<?php

namespace App\Contracts\Ticketing;

use App\Models\User;

/** Member 02's asset register. The default reads the assets table named in config/ticketing.php. */
interface AssetRegister
{
    public function isConnected(): bool;

    public function find(int $id): ?Asset;

    /** @return array<int, Asset> keyed by id */
    public function findMany(array $ids): array;

    /** @return list<Asset> limited to one office unless $officeId is null */
    public function search(string $term, ?int $officeId, int $limit = 15): array;

    public function updateCondition(int $id, string $condition, User $by, string $reference): void;
}
