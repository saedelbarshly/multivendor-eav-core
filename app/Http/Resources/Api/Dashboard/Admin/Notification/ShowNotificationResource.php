<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;


class ShowNotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $locale = app()->getLocale();

        return [
            'id'          => $this->id,
            'channel'     => $this->channel,
            'type'        => $this->type,
            'title'       => $this->data['title'][$locale] ?? $this->data['title']['en'] ?? null,
            'body'        => $this->data['body'][$locale] ?? $this->data['body']['en'] ?? null,
            'sender_data' => $this->data['sender_data'] ?? null,
            'notify_type' => $this->data['notify_type'] ?? null,
            'users_count' => $this->user_count,
        ];
    }
}
