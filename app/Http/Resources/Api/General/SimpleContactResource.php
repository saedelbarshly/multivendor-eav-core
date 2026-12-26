<?php

namespace App\Http\Resources\Api\General;

use App\Enums\ContactType;
use Illuminate\Http\Resources\Json\JsonResource;

class SimpleContactResource extends JsonResource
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
            'type'       => $this->type,
            'priority' => $this->priority,
            'ticket_type' => $this->ticket_type,
            'ticket_number' => $this->ticket_number,
            'subject'    => $this->type == ContactType::CONTACT?$this->type->getLabel() :$this->subject,
            'avatar'     => $this->user?->avatar,
            'name'       => $this->name,
            'email'      => $this->email,
            'phone'      => $this->phone,
            'phone_code' => $this->phone_code,
            'message'    => $this->message,
            'archived'   => (bool) $this->deleted_at,
            'created_at' => $this->created_at?->format('Y-m-d H:i'),
        ];
    }
}
