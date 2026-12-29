<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\LimitsToOffice;
use App\Http\Controllers\Inventory\Concerns\PicksCategory;
use App\Http\Controllers\Inventory\Concerns\SavesWithAudit;
use App\Models\AuditLog;
use App\Models\Inventory\Asset;
use App\Models\Inventory\AssetStatus;
use App\Models\Inventory\ItemCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssetController extends Controller
{
    use LimitsToOffice, PicksCategory, SavesWithAudit;

    public function index(Request $request): View
    {
        $offices = $this->officesFor($request->user());
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'office' => ['nullable', Rule::in($offices->modelKeys())],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(AssetStatus::class)],
        ]) + ['q' => null, 'office' => null, 'category' => null, 'status' => null];

        $assets = Asset::with(['category.parent', 'office', 'activeAssignment.user'])
            ->whereIn('office_id', $filters['office'] ? [$filters['office']] : $offices->modelKeys())
            ->when($filters['q'], fn ($query, $search) => $query->where(fn ($query) => $query
                ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")->orWhereLike('serial_no', "%$search%")))
            ->when($filters['category'], fn ($query, $id) => $query->whereHas('category', fn ($category) => $category
                ->where('id', $id)->orWhere('parent_id', $id)))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->orderBy('code')->paginate(20)->withQueryString();

        return view('inventory.assets.index', [
            'assets' => $assets,
            'filters' => $filters,
            'offices' => $offices->pluck('name', 'id'),
            'categories' => $this->categoryOptions(ItemCategory::with('parent')->get()),
            'statuses' => collect(AssetStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()]),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Asset);
    }

    public function store(Request $request): RedirectResponse
    {
        $offices = $this->officesFor($request->user())->where('is_active', true);
        $officeId = $request->validate(
            ['office_id' => ['required', 'integer', Rule::in($offices->modelKeys())]], [], ['office_id' => 'office']
        )['office_id'];
        $asset = new Asset;
        $asset->office_id = $officeId;
        $this->saveWithAudit($asset, $this->validated($request, $asset), 'asset.created');

        return to_route('inventory.assets.show', $asset)->with('status', "Asset {$asset->code} registered.");
    }

    public function show(Request $request, int $asset): View
    {
        $asset = $this->find($request, $asset)->load([
            'category.parent', 'office', 'activeAssignment.user', 'openMaintenance', 'documents.uploader',
        ]);

        return view('inventory.assets.show', ['asset' => $asset, 'history' => $this->history($asset)]);
    }

    public function edit(Request $request, int $asset): View
    {
        return $this->form($request, $this->find($request, $asset));
    }

    public function update(Request $request, int $asset): RedirectResponse
    {
        $asset = $this->find($request, $asset);
        $this->saveWithAudit($asset, $this->validated($request, $asset), 'asset.updated');

        return to_route('inventory.assets.show', $asset)->with('status', "Asset {$asset->code} saved.");
    }

    private function find(Request $request, int $id): Asset
    {
        return Asset::whereIn('office_id', $this->officesFor($request->user())->modelKeys())->findOrFail($id);
    }

    private function form(Request $request, Asset $asset): View
    {
        return view('inventory.assets.form', [
            'asset' => $asset,
            'categories' => $this->categoryOptions($this->allowedCategories($asset->item_category_id)),
            'offices' => $this->officesFor($request->user())->where('is_active', true)->pluck('name', 'id'),
            'officeId' => $request->user()->office_id,
        ]);
    }

    private function validated(Request $request, Asset $asset): array
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => Str::upper($request->input('code'))]);
        }

        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash:ascii', Rule::unique('assets')->ignore($asset->id)],
            'name' => ['required', 'string', 'max:150'],
            'item_category_id' => ['required', 'integer', Rule::in($this->allowedCategories($asset->item_category_id)->modelKeys())],
            'serial_no' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'purchase_cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
            'warranty_until' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('purchase_date'), 'after_or_equal:purchase_date')],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [], ['item_category_id' => 'category', 'serial_no' => 'serial number']);
    }

    /** Everything that happened to the asset, newest first. Each row is [time, what, details, who]. */
    private function history(Asset $asset): Collection
    {
        $details = AuditLog::with('user')->whereMorphedTo('auditable', $asset)
            ->whereIn('action', ['asset.created', 'asset.updated'])->orderBy('id')->get()
            ->map(fn (AuditLog $log) => [
                $log->created_at,
                $log->action === 'asset.created' ? 'Registered' : 'Details changed',
                $log->action === 'asset.created' ? null
                    : collect($log->new_values)->keys()->map(fn ($key) => str_replace(['item_', '_id', '_'], ['', '', ' '], $key))->join(', '),
                $log->user?->name,
            ]);

        $assignments = $asset->assignments()->with(['user', 'assigner', 'returnReceiver'])->get()
            ->flatMap(fn ($row) => [
                [$row->assigned_at, "Assigned to {$row->user->name}", $row->note, $row->assigner->name],
                $row->returned_at ? [$row->returned_at, "Returned by {$row->user->name}", $row->return_note, $row->returnReceiver->name] : null,
            ]);

        $transfers = $asset->transfers()->with(['fromOffice', 'toOffice', 'transferrer'])->get()
            ->map(fn ($row) => [$row->transferred_at, "Moved from {$row->fromOffice->name} to {$row->toOffice->name}", $row->note, $row->transferrer->name]);

        $maintenance = $asset->maintenance()->with(['starter', 'completer'])->get()
            ->flatMap(fn ($row) => [
                [$row->created_at, "Maintenance started ({$row->started_on->format('Y-m-d')})", collect([$row->problem, $row->vendor])->filter()->join(', '), $row->starter->name],
                $row->completed_on ? [
                    $row->updated_at, "Maintenance completed ({$row->completed_on->format('Y-m-d')})",
                    collect([$row->result, $row->cost !== null ? 'Cost '.number_format((float) $row->cost, 2) : null])->filter()->join(', '),
                    $row->completer->name,
                ] : null,
            ]);

        $documents = $asset->documents->map(fn ($row) => [$row->created_at, 'Document added', $row->name, $row->uploader->name]);

        return collect([$details, $assignments, $transfers, $maintenance, $documents])
            ->collapse()->filter()->sortByDesc(fn (array $row) => $row[0])->values();
    }
}
