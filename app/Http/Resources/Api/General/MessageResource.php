<?php

namespace App\Http\Resources\Api\General;

use App\Http\Resources\Api\General\SimpleUserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'type'          => $this->type,
            'message'       => $this->message,
            'attachments'   => $this->attachments,
            'created_at'    => $this->created_at?->format('Y-m-d H:i A'),
            'read_at'       => $this->read_at?->format('Y-m-d H:i A'),
            'reader_type'   => $this->reader_type,
            'user'          => SimpleUserResource::make($this->user),
        ];
    }
}
