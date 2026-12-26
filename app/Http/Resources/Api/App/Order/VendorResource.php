<?php

namespace App\Http\Resources\Api\App\Order;

use Illuminate\Http\Resources\Json\JsonResource;

class VendorResource extends JsonResource
{
    public $order_group_id = null;

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id'           => $this->id,
            'name'         => $this->profile?->name,
            'logo'         => $this->profile?->logo,
            'is_rated'     => $this->order_group_id ? (bool) $this->isRated($this->order_group_id) : false,
        ];
    }

    private function isRated($orderGroupId)
    {
        $query = $this->ratings()->where('order_group_id', $orderGroupId);
        
        // Filter by authenticated user if available
        if (auth()->check()) {
            $query->where('user_id', auth()->id());
        }
        
        return $query->exists();
    }
}
