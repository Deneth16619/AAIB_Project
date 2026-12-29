<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use App\Notifications\Ticketing\DeskNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('ticketing.notifications', [
            'notifications' => $request->user()->notifications()->where('type', DeskNotification::class)->paginate(20),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $found = $request->user()->notifications()->where('type', DeskNotification::class)->findOrFail($notification);
        $found->markAsRead();

        return redirect($found->data['path']);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->where('type', DeskNotification::class)->update(['read_at' => now()]);

        return redirect()->route('ticketing.notifications.index');
    }
}
