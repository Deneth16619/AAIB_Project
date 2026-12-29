<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use App\Models\Ticketing\TicketAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /** Files on the tickets this user may see. Files of internal notes stay on the ticket page. */
    public function index(Request $request): View
    {
        return view('ticketing.attachments.index', [
            'attachments' => TicketAttachment::where('is_internal', false)
                ->whereHas('ticket', fn ($q) => $q->visibleTo($request->user()))
                ->with('ticket', 'uploader')->latest('id')->paginate(config('ticketing.per_page')),
        ]);
    }

    public function show(TicketAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment->ticket);
        if ($attachment->is_internal) {
            Gate::authorize('seeInternal', $attachment->ticket);
        }
        $disk = Storage::disk(config('ticketing.attachments.disk'));
        abort_unless($disk->exists($attachment->stored_path), 404);

        return $disk->download($attachment->stored_path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
