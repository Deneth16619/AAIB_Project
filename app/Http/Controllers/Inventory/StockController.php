<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\HandlesItemLines;
use App\Http\Controllers\Inventory\Concerns\LimitsToOffice;
use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockTransaction;
use App\Models\Inventory\StockTransactionType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockController extends Controller
{
    use HandlesItemLines, LimitsToOffice;

    public function index(Request $request): View
    {
        $offices = $this->officesFor($request->user());
        $filters = $request->validate([
            'office' => ['nullable', Rule::in($offices->modelKeys())],
            'q' => ['nullable', 'string', 'max:100'],
            'low' => ['nullable', 'boolean'],
        ]);
        $office = $offices->find($filters['office'] ?? $request->user()->office_id) ?? $offices->first();
        $search = $filters['q'] ?? null;
        $onlyLow = (bool) ($filters['low'] ?? false);
        $lowIds = InventoryItem::lowAt($office?->id)->pluck('id');

        $items = InventoryItem::query()
            ->withSum(['stock as quantity' => fn ($stock) => $stock->where('office_id', $office?->id)], 'quantity')
            ->where('is_active', true)
            ->when($onlyLow, fn ($query) => $query->lowAt($office?->id))
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
            ->orderBy('name')->orderBy('id')
            ->paginate(20)->withQueryString();

        return view('inventory.stock.index', compact('offices', 'office', 'items', 'search', 'onlyLow', 'lowIds'));
    }

    public function create(Request $request, StockTransactionType $action): View
    {
        return view('inventory.stock.form', [
            'action' => $action,
            'offices' => $this->officesFor($request->user())->where('is_active', true)->pluck('name', 'id'),
            'items' => $this->activeItemOptions(),
            'officeId' => $request->integer('office') ?: $request->user()->office_id,
            'itemId' => $request->integer('item'),
        ]);
    }

    public function store(Request $request, StockTransactionType $action): RedirectResponse
    {
        $offices = $this->officesFor($request->user())->where('is_active', true);
        $adjusting = $action === StockTransactionType::Adjust;

        $data = $request->validate([
            'office_id' => ['required', 'integer', Rule::in($offices->modelKeys())],
            'inventory_item_id' => ['required', 'integer', Rule::exists('inventory_items', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', $adjusting ? 'min:0' : 'min:1', 'max:1000000'],
            'note' => [$adjusting ? 'required' : 'nullable', 'string', 'max:255'],
        ], [], ['office_id' => 'office', 'inventory_item_id' => 'item', 'note' => $adjusting ? 'reason' : 'note']);

        $office = $offices->find($data['office_id']);
        $item = InventoryItem::findOrFail($data['inventory_item_id']);
        $quantity = (int) $data['quantity'];
        $note = $data['note'] ?? null;

        $transaction = match ($action) {
            StockTransactionType::Receive => OfficeStock::move($office, $item, $action, $quantity, $request->user(), $note),
            StockTransactionType::Issue => OfficeStock::move($office, $item, $action, -$quantity, $request->user(), $note),
            StockTransactionType::Adjust => OfficeStock::adjustTo($office, $item, $quantity, $request->user(), $note),
        };

        return to_route('inventory.stock.index', ['office' => $office->id])
            ->with('status', "{$item->name}: {$office->name} now has {$transaction->balance_after} {$item->unit}.");
    }

    public function history(Request $request): View
    {
        $offices = $this->officesFor($request->user());
        $filters = $request->validate([
            'office' => ['nullable', Rule::in($offices->modelKeys())],
            'item' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::enum(StockTransactionType::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]) + ['office' => null, 'item' => null, 'type' => null, 'from' => null, 'to' => null];

        $transactions = StockTransaction::with(['office', 'item', 'user'])
            ->whereIn('office_id', $filters['office'] ? [$filters['office']] : $offices->modelKeys())
            ->when($filters['item'], fn ($query, $item) => $query->where('inventory_item_id', $item))
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->when($filters['from'], fn ($query, $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'], fn ($query, $to) => $query->where('created_at', '<=', Carbon::parse($to)->endOfDay()))
            ->latest('id')
            ->paginate(25)->withQueryString();

        return view('inventory.stock.history', [
            'transactions' => $transactions,
            'filters' => $filters,
            'offices' => $offices->pluck('name', 'id'),
            'items' => $this->itemOptions(InventoryItem::all()),
            'types' => collect(StockTransactionType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()]),
        ]);
    }
}
