<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Coupon;

use App\Models\Brand;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CouponResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'apply_on'          => $this->apply_on,
            'name'              => $this->name,
            'code'              => $this->code,
            'value'             => $this->value,
            'type'              => $this->type,
            'start_at'          => $this->start_at?->format('Y-m-d'),
            'end_at'            => $this->end_at?->format('Y-m-d'),
            'limit'             => $this->limit,
            'limit_for_user'    => $this->limit_for_user,
            'used_count'        => $this->used_count,
            'is_active'         => $this->is_active,
            'is_first_order'    => $this->is_first_order,
            
            // Polymorphic fields
            'applicable_id'     => $this->applicable_id,
            'applicable_name'   => $this->getApplicableName(),
        ];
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
            User::class => $this->applicable->merchant?->name,
            Category::class, Brand::class => $this->applicable->name,
            default => null
        };
    }
}
