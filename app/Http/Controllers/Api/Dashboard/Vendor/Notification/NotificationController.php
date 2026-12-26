<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Notification;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Vendor\Notification\NotificationResource;
use App\Models\User;
use App\Traits\ManagesNotifications;

class NotificationController extends Controller
{
    use ManagesNotifications;

    private $user;
    public function __construct()
    {
       $this->user = User::find(auth('api')->id());
    }
    public function index()
    {
        $type = request('type');

        $notifications = $this->user->notifications()
            ->when($type, function ($query) use ($type) {
                match ($type) {
                    'read'   => $query->whereNotNull('read_at'),
                    'unread' => $query->whereNull('read_at'),
                    default  => null,
                };
            })
            ->latest()
            ->paginate(20);

        // Opening the full list marks everything as read, after loading it,
        // so the response still shows which ones are new
        if (!$type) {
            $this->user->unreadNotifications()->update(['read_at' => now()]);
        }

        NotificationResource::wrap('notifications');
        return json(
           NotificationResource::collection($notifications)->response()->getData(true),
            trans('Retrieved successfully'),
            status: 'success',
            headerStatus: 200
        );
    }

    public function unReadCount()
    {
        return json($this->user->notifications()->whereNull('read_at')->count(), 'success', 'success', 200);
    }
}
