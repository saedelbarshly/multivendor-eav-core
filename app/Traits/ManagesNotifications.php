<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Reading and deleting notifications, shared by the client, driver, vendor and admin controllers.
 * The controller must have a $user property.
 */
trait ManagesNotifications
{
    /**
     * Mark one notification as read. Without a notification id, mark all of them.
     */
    public function show(Request $request, ?string $notification = null): JsonResponse
    {
        $id = $this->notificationId($request, $notification);

        $this->user->unreadNotifications()
            ->when(Str::isUuid($id), fn($query) => $query->whereKey($id))
            ->update(['read_at' => now()]);

        return json(null, trans('Marked as read'), 'success', 200);
    }

    /**
     * Delete one notification. Everything is deleted only when no id is given, or when it is "all".
     */
    public function destroy(Request $request, ?string $notification = null): JsonResponse
    {
        $id = $this->notificationId($request, $notification);

        $this->user->notifications()
            ->when($id !== null && $id !== 'all', fn($query) => $query->whereKey($id))
            ->delete();

        return json(null, trans('Deleted successfully'), 'success', 200);
    }

    /**
     * The id can come in the request, or in the URL as in notifications/{notification}.
     */
    private function notificationId(Request $request, ?string $notification): ?string
    {
        return $request->filled('id') ? (string) $request->input('id') : $notification;
    }
}
