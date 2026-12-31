<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The bell in the dashboard's header: someone's own notifications, and marking them read. */
class NotificationController extends Controller
{
    private const LATEST = 30;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(
            Notification::where('user_id', $user->id)
                ->latest()->latest('id')
                ->take(self::LATEST)
                ->get()
                ->map(fn (Notification $n) => [
                    'id' => $n->id,
                    'type' => $n->type,
                    'title' => $n->title,
                    'message' => $n->message,
                    'time' => $n->created_at->diffForHumans(),
                    'created_at' => $n->created_at,
                    'link' => $n->linkFor($user),
                    'read_at' => $n->is_read ? $n->updated_at : null,
                ])
        );
    }

    public function markRead(Request $request, int $notification): Response
    {
        Notification::where('user_id', $request->user()->id)->findOrFail($notification)->update(['is_read' => true]);

        return response()->noContent();
    }

    public function markAllRead(Request $request): Response
    {
        Notification::where('user_id', $request->user()->id)->where('is_read', false)->update(['is_read' => true]);

        return response()->noContent();
    }
}
