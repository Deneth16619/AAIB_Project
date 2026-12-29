<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\LimitsToOffice;
use App\Http\Controllers\Inventory\Concerns\MakesQrCodes;
use App\Models\Inventory\Asset;
use App\Models\Inventory\InventoryItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QrCodeController extends Controller
{
    use LimitsToOffice, MakesQrCodes;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(['items', 'assets'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $type = $filters['type'] ?? 'items';
        $search = $filters['q'] ?? null;

        $records = $this->recordsFor($request->user(), $type)
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
            ->orderBy('code')->paginate(24)->withQueryString();

        return view('inventory.qr-codes.index', [
            'records' => $records,
            'codes' => $records->getCollection()->mapWithKeys(fn ($record) => [$record->id => $this->qrSvg($record)]),
            'type' => $type,
            'search' => $search,
            'localOnly' => in_array(parse_url(config('app.url'), PHP_URL_HOST), ['localhost', '127.0.0.1'], true),
        ]);
    }

    public function labels(Request $request): View
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['items', 'assets'])],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Choose at least one label to print.']);

        $records = $this->recordsFor($request->user(), $data['type'])->whereKey($data['ids'])->orderBy('code')->get();

        return view('inventory.qr-codes.labels', [
            'records' => $records,
            'codes' => $records->mapWithKeys(fn ($record) => [$record->id => $this->qrSvg($record)]),
            'type' => $data['type'],
        ]);
    }

    private function recordsFor(User $user, string $type): Builder
    {
        abort_unless($user->can("$type.view"), 403);

        return $type === 'assets'
            ? Asset::whereIn('office_id', $this->officesFor($user)->modelKeys())
            : InventoryItem::where('is_active', true);
    }
}
