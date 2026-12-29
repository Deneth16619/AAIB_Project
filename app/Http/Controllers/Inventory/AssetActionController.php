<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\LimitsToOffice;
use App\Models\AuditLog;
use App\Models\Inventory\Asset;
use App\Models\Office;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Assign, return, transfer, maintenance and documents for one asset. */
class AssetActionController extends Controller
{
    use LimitsToOffice;

    public function create(Request $request, int $asset, string $action): View
    {
        $asset = $this->find($request, $asset);

        return view('inventory.assets.action', [
            'asset' => $asset,
            'action' => $action,
            'employees' => $action === 'assign'
                ? User::where('is_active', true)->where('office_id', $asset->office_id)->orderBy('name')->pluck('name', 'id') : [],
            'offices' => $action === 'transfer'
                ? Office::where('is_active', true)->whereKeyNot($asset->office_id)->orderBy('name')->pluck('name', 'id') : [],
        ]);
    }

    public function assign(Request $request, int $asset): RedirectResponse
    {
        $asset = $this->find($request, $asset);
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['user_id' => 'employee']);
        $holder = User::findOrFail($data['user_id']);
        $asset->assignTo($holder, $request->user(), $data['note'] ?? null);

        return $this->done($asset, "{$asset->code} is assigned to {$holder->name}.");
    }

    public function return(Request $request, int $asset): RedirectResponse
    {
        $asset = $this->find($request, $asset);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $asset->takeBack($request->user(), $data['note'] ?? null);

        return $this->done($asset, "{$asset->code} is returned.");
    }

    public function transfer(Request $request, int $asset): RedirectResponse
    {
        $asset = $this->find($request, $asset);
        $data = $request->validate([
            'to_office_id' => ['required', 'integer', Rule::exists('offices', 'id')->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['to_office_id' => 'office']);
        $office = Office::findOrFail($data['to_office_id']);
        $asset->transferTo($office, $request->user(), $data['note'] ?? null);

        // The user may not be allowed to open the asset at its new office.
        return to_route('inventory.assets.index')->with('status', "{$asset->code} is moved to {$office->name}.");
    }

    public function maintenance(Request $request, int $asset): RedirectResponse
    {
        $asset = $this->find($request, $asset);
        $asset->startMaintenance($request->validate([
            'problem' => ['required', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'started_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]), $request->user());

        return $this->done($asset, "{$asset->code} is in maintenance.");
    }

    public function complete(Request $request, int $asset): RedirectResponse
    {
        $asset = $this->find($request, $asset);
        $asset->completeMaintenance($request->validate([
            'result' => ['required', 'string', 'max:255'],
            'cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
            'completed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]), $request->user());

        return $this->done($asset, "Maintenance of {$asset->code} is completed.");
    }

    public function document(Request $request, int $asset): RedirectResponse
    {
        $asset = $this->find($request, $asset);
        $request->validate([
            // "mimes" checks what is in the file, "extensions" checks its name.
            'document' => ['required', 'file', 'max:2048', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png'],
        ], ['document.uploaded' => 'The file could not be uploaded. It may be larger than 2 MB.']);
        $file = $request->file('document');
        $path = $file->store("inventory/assets/{$asset->id}", 'local');
        abort_if($path === false, 500, 'The file could not be saved.');

        try {
            DB::transaction(function () use ($asset, $file, $path, $request) {
                $document = $asset->documents()->create([
                    'name' => mb_substr($file->getClientOriginalName(), -255),
                    'path' => $path,
                    'size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);
                AuditLog::record('asset.document_added', $asset, null, ['name' => $document->name]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }

        return $this->done($asset, 'Document added.');
    }

    public function download(Request $request, int $asset, int $document): StreamedResponse
    {
        $document = $this->find($request, $asset)->documents()->findOrFail($document);

        return Storage::disk('local')->download($document->path, $document->name, ['X-Content-Type-Options' => 'nosniff']);
    }

    private function find(Request $request, int $id): Asset
    {
        return Asset::whereIn('office_id', $this->officesFor($request->user())->modelKeys())->findOrFail($id);
    }

    private function done(Asset $asset, string $message): RedirectResponse
    {
        return to_route('inventory.assets.show', $asset)->with('status', $message);
    }
}
