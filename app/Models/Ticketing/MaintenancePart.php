<?php

namespace App\Models\Ticketing;

use App\Enums\Ticketing\PartStatus;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenancePart extends Model
{
    protected $fillable = [
        'record_id', 'inventory_item_id', 'item_name', 'quantity', 'unit_cost', 'status', 'note', 'decision_note',
        'approval_request_id', 'stock_reference', 'return_reference', 'requested_by', 'decided_by', 'issued_by',
        'decided_at', 'issued_at', 'returned_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => PartStatus::class,
            'quantity' => 'integer',
            'decided_at' => 'datetime',
            'issued_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRecord::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class);
    }
}
