<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->integer('perPage', 20), 1), 50);
        $notifications = $request->user()->appNotifications()->latest()->paginate($perPage);

        return ApiResponse::data(
            $notifications->getCollection()->map(fn (UserNotification $notification) => $this->notification($notification))->values(),
            message: 'Notifications loaded successfully.',
            meta: [
                'current_page' => $notifications->currentPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
                'last_page' => $notifications->lastPage(),
                'unreadCount' => $request->user()->appNotifications()->whereNull('read_at')->count(),
            ],
            links: [
                'prev' => $notifications->previousPageUrl(),
                'next' => $notifications->nextPageUrl(),
            ],
        );
    }

    public function markRead(Request $request, string $notificationId): JsonResponse
    {
        $notification = $this->owned($request, $notificationId);
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return ApiResponse::data($this->notification($notification->fresh()), message: 'Notification marked as read.');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->appNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        return ApiResponse::data(['unreadCount' => 0], message: 'All notifications marked as read.');
    }

    public function destroy(Request $request, string $notificationId): JsonResponse
    {
        $this->owned($request, $notificationId)->delete();

        return ApiResponse::success('Notification deleted.');
    }

    private function owned(Request $request, string $notificationId): UserNotification
    {
        return $request->user()->appNotifications()->where('public_id', $notificationId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function notification(UserNotification $notification): array
    {
        return [
            'id' => $notification->public_id,
            'eventKey' => $notification->event_key,
            'title' => $notification->title,
            'body' => $notification->body,
            'route' => $notification->route,
            'data' => $notification->data ?? (object) [],
            'isRead' => $notification->read_at !== null,
            'readAt' => $notification->read_at?->toIso8601String(),
            'createdAt' => $notification->created_at?->toIso8601String(),
        ];
    }
}
