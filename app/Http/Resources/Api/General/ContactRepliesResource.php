<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\SimpleUserResource;

class ContactRepliesResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id'         => $this->id,
            'reply'      => $this->reply,
            'files'      => $this->files,  
            'sender'     => SimpleUserResource::make($this->sender),
            'created_at' => $this->created_at?->format('Y-m-d H:i'),
        ];
    }
}
