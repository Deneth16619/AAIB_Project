<?php

namespace App\Models\Inventory;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetAssignment extends Model
{
    public $timestamps = false;

    protected $fillable = ['asset_id', 'active_asset_id', 'user_id', 'assigned_by', 'assigned_at', 'note', 'returned_to', 'returned_at', 'return_note'];

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function returnReceiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_to');
    }
}
