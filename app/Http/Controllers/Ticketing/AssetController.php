<?php

namespace App\Http\Controllers\Ticketing;

use App\Contracts\Ticketing\Asset;
use App\Contracts\Ticketing\AssetRegister;
use App\Contracts\Ticketing\StockItem;
use App\Contracts\Ticketing\StockService;
use App\Http\Controllers\Controller;
use App\Models\Ticketing\MaintenanceRecord;
use App\Models\Ticketing\Ticket;
use App\Services\Ticketing\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only look at Member 02's assets and items. */
class AssetController extends Controller
{
    /** Repair history of one asset, limited to what the user may see. */
    public function show(Request $request, int $asset, AssetRegister $assets): View
    {
        $user = $request->user();
        $records = MaintenanceRecord::visibleTo($user)->where('asset_id', $asset)
            ->with('technician', 'parts')->latest('id')->get();
        $tickets = Ticket::visibleTo($user)->where('asset_id', $asset)->with('category')->latest('id')->get();
        abort_if($records->isEmpty() && $tickets->isEmpty(), 404);

        return view('ticketing.assets.show', ['id' => $asset, 'asset' => $assets->find($asset), 'records' => $records, 'tickets' => $tickets]);
    }

    public function searchAssets(Request $request, AssetRegister $assets, TicketService $tickets): JsonResponse
    {
        $found = $assets->search($this->term($request), $tickets->assetOffice($request->user()));

        return response()->json(array_map(fn (Asset $a) => ['id' => $a->id, 'label' => $a->label(), 'hint' => $a->serial ?? ''], $found));
    }

    public function searchItems(Request $request, StockService $stock): JsonResponse
    {
        return response()->json(array_map(fn (StockItem $i) => [
            'id' => $i->id,
            'label' => $i->label(),
            'hint' => $i->available === null ? '' : trim("{$i->available} {$i->unit}").' in stock',
        ], $stock->search($this->term($request))));
    }

    private function term(Request $request): string
    {
        return $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];
    }
}
