<?php

namespace App\Models\Inventory;

use App\Models\Inventory\Concerns\ChangesStatus;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockRequest extends Model
{
    use ChangesStatus;

    protected $fillable = [
        'office_id', 'requested_by', 'status', 'purpose', 'decided_by',
        'decided_at', 'decision_note', 'issued_by', 'issued_at',
    ];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => StockRequestStatus::class,
            'decided_at' => 'datetime',
            'issued_at' => 'datetime',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockRequestItem::class);
    }

    public function decide(bool $approve, User $user, ?string $note = null): void
    {
        $this->changeStatus(
            StockRequestStatus::Pending,
            $approve ? StockRequestStatus::Approved : StockRequestStatus::Rejected,
            ['decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note],
            $approve ? 'stock_request.approved' : 'stock_request.rejected',
        );
    }

    /** Takes every line out of the office's stock. If one line is short, nothing is issued. */
    public function issue(User $user): void
    {
        $this->changeStatus(
            StockRequestStatus::Approved,
            StockRequestStatus::Issued,
            ['issued_by' => $user->id, 'issued_at' => now()],
            'stock_request.issued',
            function (self $request) use ($user) {
                // Always lock stock in the same order, so two requests cannot block each other.
                foreach ($request->lines()->with('item')->orderBy('inventory_item_id')->get() as $line) {
                    OfficeStock::move(
                        $request->office, $line->item, StockTransactionType::Issue, -$line->quantity,
                        $user, "Stock request #{$request->id}", $request,
                    );
                }
            },
        );
    }
}
