<?php

namespace App\Modules\Communication\Http\Controllers;

use App\Modules\Communication\Models\Notification;
use App\Modules\Communication\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in person's in-app notifications. */
class NotificationController
{
    public function index(Request $request, Notifier $notifier): JsonResponse
    {
        $items = $notifier->inbox($request->user(), $request->boolean('unread'));

        return response()->json(['data' => $items, 'unread' => $items->whereNull('read_at')->count()]);
    }

    public function read(Request $request, Notification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        $notification->forceFill(['read_at' => $notification->read_at ?? now(), 'status' => 'READ'])->save();

        return response()->json(['data' => $notification]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $count = Notification::query()->where('user_id', $request->user()->id)->where('channel', 'IN_APP')->whereNull('read_at')
            ->update(['read_at' => now(), 'status' => 'READ']);

        return response()->json(['data' => ['marked' => $count]]);
    }
}
