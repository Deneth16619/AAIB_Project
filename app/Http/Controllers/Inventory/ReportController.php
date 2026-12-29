<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\LimitsToOffice;
use App\Http\Controllers\Inventory\Concerns\PicksCategory;
use App\Models\Inventory\Asset;
use App\Models\Inventory\AssetAssignment;
use App\Models\Inventory\ItemCategory;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockTransaction;
use App\Models\Inventory\StockTransferItem;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use LimitsToOffice, PicksCategory;

    private const REPORTS = [
        'stock' => 'Current stock',
        'low-stock' => 'Low stock',
        'movements' => 'Stock movements',
        'transfers' => 'Transfers',
        'assets' => 'Asset list',
        'assigned-assets' => 'Assigned assets',
    ];

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        [$columns, $query, $row, $dateMeaning] = $this->report($request, $filters);

        return view('inventory.reports.index', [
            'reports' => self::REPORTS,
            'filters' => $filters,
            'columns' => $columns,
            'rows' => $query->paginate(50)->withQueryString()->through($row),
            'dateMeaning' => $dateMeaning,
            'offices' => $this->officesFor($request->user())->pluck('name', 'id'),
            'categories' => $this->categoryOptions(ItemCategory::with('parent')->get()),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        [$columns, $query, $row] = $this->report($request, $filters);

        return response()->streamDownload(function () use ($columns, $query, $row) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF"); // lets Excel read Sinhala and Tamil text
            fputcsv($file, $columns, escape: '');

            foreach ($query->lazy(500) as $record) {
                fputcsv($file, array_map($this->safeCell(...), $row($record)), escape: '');
            }

            fclose($file);
        }, "{$filters['report']}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'report' => ['nullable', Rule::in(array_keys(self::REPORTS))],
            'office' => ['nullable', Rule::in($this->officesFor($request->user())->modelKeys())],
            'category' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]) + ['report' => null, 'office' => null, 'category' => null, 'from' => null, 'to' => null];
        $filters['report'] ??= 'stock';

        return $filters;
    }

    /** @return array{0: list<string>, 1: Builder, 2: Closure, 3: ?string} columns, query, row values, what the dates mean */
    private function report(Request $request, array $filters): array
    {
        $offices = $filters['office'] ? [$filters['office']] : $this->officesFor($request->user())->modelKeys();
        $category = fn (string $relation) => fn (Builder $query) => $query->when($filters['category'], fn ($query, $id) => $query
            ->whereHas($relation, fn ($category) => $category->where(fn ($category) => $category->where('id', $id)->orWhere('parent_id', $id))));
        $dates = fn (string $column) => fn (Builder $query) => $query
            ->when($filters['from'], fn ($query, $from) => $query->where($column, '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'], fn ($query, $to) => $query->where($column, '<=', Carbon::parse($to)->endOfDay()));

        return match ($filters['report']) {
            'stock', 'low-stock' => [
                ['Office', 'Code', 'Item', 'Category', 'In stock', 'Unit', 'Reorder level'],
                OfficeStock::with(['office', 'item.category.parent'])->whereIn('office_id', $offices)
                    ->tap($category('item.category'))
                    ->when($filters['report'] === 'low-stock', fn ($query) => $query->whereHas('item', fn ($item) => $item
                        ->where('is_active', true)->whereColumn('office_stock.quantity', '<=', 'inventory_items.reorder_level')))
                    ->orderBy('office_id')->orderBy('inventory_item_id'),
                fn (OfficeStock $row) => [
                    $row->office->name, $row->item->code, $row->item->name, $row->item->category->fullName(),
                    $row->quantity, $row->item->unit, $row->item->reorder_level,
                ],
                null,
            ],
            'movements' => [
                ['Time', 'Office', 'Code', 'Item', 'Type', 'Change', 'Balance', 'By', 'Note'],
                StockTransaction::with(['office', 'item', 'user'])->whereIn('office_id', $offices)
                    ->tap($category('item.category'))->tap($dates('created_at'))->orderByDesc('id'),
                fn (StockTransaction $row) => [
                    $row->created_at->format('Y-m-d H:i'), $row->office->name, $row->item->code, $row->item->name,
                    $row->type->label(), $row->quantity, $row->balance_after, $row->user->name, $row->note,
                ],
                'the day the stock moved',
            ],
            'transfers' => [
                ['Transfer', 'Created', 'From', 'To', 'Code', 'Item', 'Quantity', 'Status', 'Sent', 'Received'],
                StockTransferItem::with(['transfer.fromOffice', 'transfer.toOffice', 'item'])
                    ->whereHas('transfer', fn ($transfer) => $transfer->tap($dates('created_at'))->where(fn ($transfer) => $transfer
                        ->whereIn('from_office_id', $offices)->orWhereIn('to_office_id', $offices)))
                    ->tap($category('item.category'))->orderByDesc('stock_transfer_id')->orderBy('id'),
                fn (StockTransferItem $row) => [
                    $row->stock_transfer_id, $row->transfer->created_at->format('Y-m-d'), $row->transfer->fromOffice->name,
                    $row->transfer->toOffice->name, $row->item->code, $row->item->name, $row->quantity, $row->transfer->status->label(),
                    $row->transfer->sent_at?->format('Y-m-d H:i'), $row->transfer->received_at?->format('Y-m-d H:i'),
                ],
                'the day the transfer was created',
            ],
            'assets' => [
                ['Code', 'Name', 'Category', 'Serial number', 'Office', 'Status', 'Purchased', 'Cost', 'Warranty until'],
                Asset::with(['category.parent', 'office'])->whereIn('office_id', $offices)
                    ->tap($category('category'))
                    // A date without a time, so it is compared as it is.
                    ->when($filters['from'], fn ($query, $from) => $query->where('purchase_date', '>=', $from))
                    ->when($filters['to'], fn ($query, $to) => $query->where('purchase_date', '<=', $to))
                    ->orderBy('code'),
                fn (Asset $row) => [
                    $row->code, $row->name, $row->category->fullName(), $row->serial_no, $row->office->name, $row->status->label(),
                    $row->purchase_date?->format('Y-m-d'), $row->purchase_cost, $row->warranty_until?->format('Y-m-d'),
                ],
                'the purchase date',
            ],
            'assigned-assets' => [
                ['Code', 'Asset', 'Category', 'Office', 'Assigned to', 'Since', 'Assigned by', 'Note'],
                AssetAssignment::with(['asset.category.parent', 'asset.office', 'user', 'assigner'])->whereNull('returned_at')
                    ->whereHas('asset', fn ($asset) => $asset->whereIn('office_id', $offices))
                    ->tap($category('asset.category'))->tap($dates('assigned_at'))->orderByDesc('id'),
                fn (AssetAssignment $row) => [
                    $row->asset->code, $row->asset->name, $row->asset->category->fullName(), $row->asset->office->name,
                    $row->user->name, $row->assigned_at->format('Y-m-d'), $row->assigner->name, $row->note,
                ],
                'the day the asset was assigned',
            ],
        };
    }

    /** Text that starts like a formula could run in Excel, so it gets a leading quote. */
    private function safeCell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'$value" : $value;
    }
}
