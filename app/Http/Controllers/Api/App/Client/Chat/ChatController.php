<?php

namespace App\Http\Controllers\Api\App\Client\Chat;

use App\Enums\OrderStatus;
use App\Events\MessageSentEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\App\Chat\MessageRequest;
use App\Http\Resources\Api\General\MessageResource;
use App\Http\Resources\Api\General\SimpleUserResource;
use App\Models\Message;
use App\Models\OrderGroup;
use App\Models\User;

class ChatController extends Controller
{
    protected \Illuminate\Contracts\Auth\Authenticatable|null|User $user;
    public function __construct()
    {
        $this->user = User::getUserOrGuest();
    }

    public function show($id)
    {
        $order = OrderGroup::where('client_id', $this->user->id)->where('id', $id)->firstOrFail();
        $messages = Message::where('order_id', $id)
            ->with(['user', 'media'])
            ->latest()
            ->paginate(request()->per_page ?? 10);

        $messageIds = $messages
            ->where('user_id', '!=', $this->user->id)
            ->whereNull('read_at')
            ->pluck('id');

        if ($messageIds->isNotEmpty()) {
            Message::whereIn('id', $messageIds)->update(['read_at' => now(), 'reader_type' => 'client']);
        }
        return json(
            [
                'driver'   => SimpleUserResource::make($order->driver),
                'messages' => MessageResource::collection($messages)->response()->getData(true),
            ],
            trans('messages'),
            'success',
            200
        );
    }


    public function store(MessageRequest $request)
    {
        $order = OrderGroup::where('client_id', $this->user->id)->where('id', $request->orderId)->firstOrFail();
        if (!in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PROCESSING, OrderStatus::IN_THE_WAY, OrderStatus::DELIVERED])) {
            return json(null, trans('Chat in view mode now'), 'error', 400);
        }
        $message = Message::create([
            'user_id' => $this->user->id,
            'order_id' => $request->orderId,
            'type' => $request->type,
            'message' => $request->message
        ])->fresh();

        if ($request->filled('media.media')) {
            $message->syncMedia($request->input('media.media'), 'attachments');
        }

        event(new MessageSentEvent($order,$order->driver,$message));
        return json(MessageResource::make($message), trans('Sent successfully'), 'success', 200);
    }

}
