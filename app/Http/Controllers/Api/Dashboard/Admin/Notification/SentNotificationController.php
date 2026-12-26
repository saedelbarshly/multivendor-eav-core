<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Notification;

use App\Models\User;
use App\Enums\UserType;
use App\Filter\UserFilter;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Modules\Notification\Models\NotificationGroup;
use Modules\Notification\Jobs\ManagementNotificationJob;
use App\Http\Requests\Api\Dashboard\Admin\Notification\NotificationRequest;
use App\Http\Resources\Api\Dashboard\Admin\Notification\{SentNotificationResource, UserResource, ShowNotificationResource};

class SentNotificationController extends Controller
{
    public function index()
    {
        $notifications = NotificationGroup::query()
            ->orderByDesc('created_at')
            ->paginate(10);
        SentNotificationResource::wrap('notifications');
        return json(SentNotificationResource::collection($notifications)->response()->getData(true));
    }

    public function show($id)
    {
        $notification = NotificationGroup::findOrFail($id);

        $notifications = $notification->notifications()->with('notifiable')->get();

        $users = $notifications->map(function ($notif) {
            $user = $notif->notifiable;
            if ($user) {
                return [
                    'id'        => $user->id,
                    'name'      => $user->name,
                    'user_type' => $user->user_type,
                    'avatar'    => $user->avatar,
                    'is_read'   => $notif->read_at !== null,
                ];
            }
            return null;
        })->filter()->unique('id')->values();

        // Paginate users
        $page = request()->get('page', 1);
        $perPage = 25;
        $paginated = new \Illuminate\Pagination\LengthAwarePaginator(
            $users->forPage($page, $perPage),
            $users->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        return json([
            'notification' => ShowNotificationResource::make($notification),
            'users'        => $paginated,
        ]);
    }

    public function store(NotificationRequest $request)
    {
        $data = [
            'sender_data' => config('app.name'),
            'notify_type' => 'management',
            'title'       => $request->title,
            'body'        => $request->body,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => [],
        ];


        $group = NotificationGroup::create([
            'data' => $data,
            'type' => $request->type,
            'channel' => $request->channel,
            'is_all' => $request->user_ids == 'all'
        ]);

        $requestData = [
            'data' => $data,
            'channel' => $request->channel,
            'type' => $request->type,
            'user_ids' => $request->user_ids,
        ];

        ManagementNotificationJob::dispatch($data, $requestData, $group);
        return response()->json(['status' => 'success', 'data' => null, 'messages' => trans('Sent successfully')]);
    }

    public function destroy($id)
    {
        $notification = NotificationGroup::findOrFail($id);
        $notification->delete();
        return json(null, trans('Deleted successfully'), 'success', 200);
    }

    public function users(UserFilter $filter)
    {
        $users = User::active()->whereIn('user_type', [UserType::VENDOR, UserType::CLIENT, UserType::DRIVER])
            ->filter($filter)->paginate(10);
        UserResource::wrap('users');
        return json(UserResource::collection($users));
    }
}
