<?php

namespace App\Http\Controllers\Api\App\Driver\Notification;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\App\Notification\NotificationResource;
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
        $notifications = $this->user->notifications()->when(request()->type != null, function ($query) {
            if (request()->type == 'read') {
                $query->where('read_at', '!=', null);
            } elseif (request()->type == 'unread') {
                $query->where('read_at', null);
            }
        })->latest()->paginate(20);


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
