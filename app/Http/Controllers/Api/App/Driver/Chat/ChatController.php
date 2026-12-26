<?php

namespace App\Http\Controllers\Api\App\Driver\Chat;

use App\Enums\OrderStatus;
use App\Events\MessageSentEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\App\Chat\MessageRequest;
use App\Http\Resources\Api\General\MessageResource;
use App\Http\Resources\Api\General\SimpleUserResource;
use App\Models\Message;
use App\Models\OrderGroup;

class ChatController extends Controller
{
    public function show($id)
    {
        $order = OrderGroup::where('driver_id', auth('api')->id())->where('id', $id)->firstOrFail();
        $messages = Message::where('order_id', $id)->with(['user', 'media'])->latest()->paginate(request()->per_page ?? 15);

        $messageIds = $messages
            ->where('user_id', '!=', auth('api')->id())
            ->whereNull('read_at')
            ->pluck('id');

        if ($messageIds->isNotEmpty()) {
            Message::whereIn('id', $messageIds)->update(['read_at' => now(), 'reader_type' => 'driver']);
        }

        return json(
            [
                'client'   => SimpleUserResource::make($order->client),
                'messages' => MessageResource::collection($messages)->response()->getData(true),
            ],
            trans('messages'),
            'success',
            200
        );
    }

    public function store(MessageRequest $request){
        $order = OrderGroup::where('driver_id', auth('api')->id())
            ->where('id', $request->orderId)
            ->first();
            
        if (!$order) {
            return json(null, trans('Order not found or you are not assigned to this order'), 'error', 404);
        }
        
        if (!in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PROCESSING, OrderStatus::IN_THE_WAY, OrderStatus::DELIVERED])) {
            return json(null, trans('Chat in view mode now'), 'error', 400);
        }
        
        $message = Message::create([
            'user_id' => auth('api')->id(),
            'order_id' => $request->orderId,
            'type' => $request->type,
            'message' => $request->message
        ])->fresh();

        if ($request->filled('media.media')) {
            $message->syncMedia($request->input('media.media'), 'attachments');
        }

        event(new MessageSentEvent($order, $order->client, $message));
        return json(MessageResource::make($message), trans('Sent successfully'), 'success', 200);
    }

}
