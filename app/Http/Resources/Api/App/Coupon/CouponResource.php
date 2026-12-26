<?php

namespace App\Http\Resources\Api\App\Coupon;

use Illuminate\Http\Resources\Json\JsonResource;

class CouponResource extends JsonResource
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
            'id'              => (int) $this->id,
            'client_type'     => $this->client_type,
            'apply_on'        => $this->apply_on,
            'code'            => (string) $this->code,
            'name'            => (string) $this->name,
            'description'     => (string) $this->description,
            'type'            => $this->type,
            'value'           => (float) $this->value,
            'start_at'        => $this->start_at,  
            'end_at'          => $this->end_at,
            'is_first_order'  => $this->is_first_order,
                 // Polymorphic fields
            'applicable_id'     => $this->applicable_id,
            'applicable_type'   => $this->getApplicableType(),
            'applicable_name'   => $this->getApplicableName(),
        ];
    }

    /**
     * Get the base class name of the applicable type
     */
    private function getApplicableType(): ?string
    {
        if (!$this->applicable_type) {
            return null;
        }

        return match ($this->applicable_type) {
            \App\Models\User::class => 'Vendor',
            \App\Models\Category::class => 'Category',
            \App\Models\Brand::class => 'Brand',
            default => class_basename($this->applicable_type)
        };
    }

    /**
     * Get the name of the applicable model
     */
    private function getApplicableName(): ?string
    {
        if (!$this->applicable) {
            return null;
        }

        return match ($this->applicable_type) {
            \App\Models\User::class => $this->applicable->profile?->name,
            \App\Models\Category::class, \App\Models\Brand::class => $this->applicable->name,
            default => null
        };
    }
}

