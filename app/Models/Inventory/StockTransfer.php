<?php

namespace App\Models\Inventory;

use App\Models\Inventory\Concerns\ChangesStatus;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    use ChangesStatus;

    protected $fillable = [
        'from_office_id', 'to_office_id', 'status', 'note', 'created_by', 'sent_by', 'sent_at',
        'received_by', 'received_at', 'cancelled_by', 'cancelled_at',
    ];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => StockTransferStatus::class,
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function fromOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'from_office_id');
    }

    public function toOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'to_office_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    /** Takes the stock out of the sending office. */
    public function send(User $user): void
    {
        $this->changeStatus(
            StockTransferStatus::Draft, StockTransferStatus::Sent,
            ['sent_by' => $user->id, 'sent_at' => now()], 'stock_transfer.sent',
            fn (self $transfer) => $transfer->moveStock($transfer->fromOffice, StockTransactionType::TransferOut, -1, $user),
        );
    }

    /** Adds the stock to the receiving office. */
    public function receive(User $user): void
    {
        $this->changeStatus(
            StockTransferStatus::Sent, StockTransferStatus::Received,
            ['received_by' => $user->id, 'received_at' => now()], 'stock_transfer.received',
            fn (self $transfer) => $transfer->moveStock($transfer->toOffice, StockTransactionType::TransferIn, 1, $user),
        );
    }

    /** Only before sending, so there is no stock to give back. */
    public function cancel(User $user): void
    {
        $this->changeStatus(
            StockTransferStatus::Draft, StockTransferStatus::Cancelled,
            ['cancelled_by' => $user->id, 'cancelled_at' => now()], 'stock_transfer.cancelled',
        );
    }

    private function moveStock(Office $office, StockTransactionType $type, int $direction, User $user): void
    {
        foreach ($this->lines()->with('item')->orderBy('inventory_item_id')->get() as $line) {
            OfficeStock::move($office, $line->item, $type, $direction * $line->quantity, $user, "Transfer #{$this->id}", $this);
        }
    }
}
