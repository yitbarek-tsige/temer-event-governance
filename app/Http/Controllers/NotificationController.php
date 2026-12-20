<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function open(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()->hasAny(['csco', 'ld_manager']), 403);

        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $eventId = $notification->data['event_id'] ?? null;
        abort_unless($eventId && DB::table('events')->where('id', $eventId)->exists(), 404);
        $notification->markAsRead();

        return redirect()->route('events.show', ['id' => $eventId]);
    }
}
