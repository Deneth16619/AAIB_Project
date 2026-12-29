<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use App\Models\Ticketing\MaintenancePart;
use App\Models\Ticketing\MaintenanceRecord;
use App\Services\Ticketing\PartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PartController extends Controller
{
    public function __construct(private readonly PartService $parts) {}

    public function store(Request $request, MaintenanceRecord $record): RedirectResponse
    {
        Gate::authorize('view', $record);
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'between:1,10000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->parts->request($request->user(), $record, (int) $data['item_id'], (int) $data['quantity'], $data['note'] ?? null);

        return $this->done($record->id, 'The part has been requested.');
    }

    public function update(Request $request, MaintenancePart $part, string $action): RedirectResponse
    {
        Gate::authorize('view', $part->record);
        $user = $request->user();
        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;

        match ($action) {
            'approve' => $this->parts->decide($user, $part, true, $note),
            'reject' => $this->parts->decide($user, $part, false, $note),
            'issue' => $this->parts->issue($user, $part),
            'return' => $this->parts->returnToStock($user, $part),
            'cancel' => $this->parts->cancel($user, $part),
        };

        return $this->done($part->record_id, "{$part->item_name}: {$part->fresh()->status->label()}.");
    }

    private function done(int $recordId, string $message): RedirectResponse
    {
        return redirect()->route('ticketing.maintenance.show', $recordId)->with('status', $message);
    }
}
