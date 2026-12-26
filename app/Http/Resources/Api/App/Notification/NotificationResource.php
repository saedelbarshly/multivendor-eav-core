<?php

namespace App\Http\Resources\Api\App\Notification;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $baseData = [
            'id'            => (string) $this->id,
            'icon'          => $this->data['icon'] ?? null,
            'notify_id'     => $this->data['notify_id'] ?? null,
            'notify_type'   => $this->data['notify_type'] ?? null,
            'created_time'  => $this->created_at->diffForHumans(),
            'created_at'    => date('d/m/Y', strtotime($this->created_at)),
            'read_at'       => Carbon::parse($this->read_at)->format('Y-m-d H:i A:s'),
            'is_read'       => !is_null($this->read_at),
        ];

        if (isset($this->data['notify_type']) && $this->data['notify_type'] === 'management') {
            $locale = app()->getLocale();
            return array_merge($baseData, [
                'title'     => $this->data['title'][$locale] ?? $this->data['title']['en'],
                'body'      => $this->data['body'][$locale] ?? $this->data['body']['en'],
            ]);
        }
        return array_merge($baseData, [
            'title' => __($this->data['title'],$this->data['params'] ?? []),
            'body'  => __($this->data['body'],$this->data['params'] ?? []),
        ]);
    }
}
