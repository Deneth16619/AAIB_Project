<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\LimitsToOffice;
use App\Http\Controllers\Inventory\Concerns\PicksCategory;
use App\Http\Controllers\Inventory\Concerns\SavesWithAudit;
use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\ItemCategory;
use App\Models\Inventory\StockTransferItem;
use App\Models\Inventory\StockTransferStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ItemController extends Controller
{
    use LimitsToOffice, PicksCategory, SavesWithAudit;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
        ]) + ['q' => null, 'category' => null, 'status' => null];
        $filters['status'] ??= 'active';

        $items = InventoryItem::with('category.parent')
            ->when($filters['q'], fn ($query, $search) => $query->where(fn ($query) => $query
                ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
            // A main category also shows the items in its subcategories.
            ->when($filters['category'], fn ($query, $id) => $query->whereHas('category', fn ($category) => $category
                ->where('id', $id)->orWhere('parent_id', $id)))
            ->when($filters['status'] !== 'all', fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('name')->orderBy('id')
            ->paginate(20)->withQueryString();

        return view('inventory.items.index', [
            'items' => $items,
            'filters' => $filters,
            'categories' => $this->categoryOptions(ItemCategory::with('parent')->get()),
        ]);
    }

    public function create(): View
    {
        return $this->form(new InventoryItem);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveWithAudit($item = new InventoryItem, $this->validated($request, $item), 'item.created');

        return to_route('inventory.items.index')->with('status', "Item {$item->code} added.");
    }

    /** Printed QR codes open this page. */
    public function show(Request $request, InventoryItem $item): View
    {
        return view('inventory.items.show', [
            'item' => $item->load('category.parent'),
            'stock' => $item->stock()->with('office')
                ->whereIn('office_id', $this->officesFor($request->user())->modelKeys())->get()->sortBy('office.name'),
        ]);
    }

    public function edit(InventoryItem $item): View
    {
        return $this->form($item);
    }

    public function update(Request $request, InventoryItem $item): RedirectResponse
    {
        $this->saveWithAudit($item, $this->validated($request, $item), 'item.updated');

        return to_route('inventory.items.index')->with('status', "Item {$item->code} saved.");
    }

    public function status(Request $request, InventoryItem $item): RedirectResponse
    {
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];

        if (! $active && $item->stock()->where('quantity', '>', 0)->exists()) {
            return back()->withErrors(['status' => "{$item->code} is still in stock. Issue or adjust it to 0 in every office first."]);
        }

        if (! $active && StockTransferItem::where('inventory_item_id', $item->id)
            ->whereRelation('transfer', 'status', StockTransferStatus::Sent)->exists()) {
            return back()->withErrors(['status' => "{$item->code} is on its way to another office. Confirm that transfer first."]);
        }

        if ($active && ! $item->category->is_active) {
            return back()->withErrors(['status' => "Activate the category \"{$item->category->name}\" first."]);
        }

        $this->saveWithAudit($item, ['is_active' => $active], $active ? 'item.activated' : 'item.deactivated');

        return back()->with('status', "Item {$item->code} ".($active ? 'activated.' : 'deactivated.'));
    }

    private function form(InventoryItem $item): View
    {
        return view('inventory.items.form', [
            'item' => $item,
            'categories' => $this->categoryOptions($this->allowedCategories($item->item_category_id)),
        ]);
    }

    private function validated(Request $request, InventoryItem $item): array
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => Str::upper($request->input('code'))]);
        }

        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash:ascii', Rule::unique('inventory_items')->ignore($item->id)],
            'name' => ['required', 'string', 'max:150'],
            'item_category_id' => ['required', 'integer', Rule::in($this->allowedCategories($item->item_category_id)->modelKeys())],
            'unit' => ['required', 'string', 'max:20'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [], ['item_category_id' => 'category']);
    }
}
