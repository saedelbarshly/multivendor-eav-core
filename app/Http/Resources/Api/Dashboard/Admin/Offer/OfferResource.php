<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Offer;

use App\Http\Resources\Api\Dashboard\Admin\Featuer\FeatureResource as VariantFeatureResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OfferResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing('model');

        // Get the model (could be Product or Variant)
        $model = $this->model;

        // If it's a Variant, get the product; otherwise use the model itself
        $product = $model instanceof \App\Models\Variant ? $model->product : $model;

        return [
            'id' => $this->id,
            'model_type' => class_basename($this->model_type),
            'product' => [
                'id' => $product?->id,
                'name' => $product?->name,
                'main' => $product?->main,
            ],
            'variant' => $model instanceof \App\Models\Variant ? [
                'id' => $model->id,
                'product_id' => $model->product_id,
                'features' => VariantFeatureResource::collection($model->variantFeatures),
            ] : null,
            'vendor' => [
                'id' => $product?->user_id,
                'name' => $product?->user?->profile?->name,
                'logo' => $product?->user?->profile?->logo,
            ],
            'discount' => $this->discount,
            'start_at' => $this->start_at?->format('Y-m-d'),
            'end_at' => $this->end_at?->format('Y-m-d'),
            'is_active' => $this->is_active,
            'is_expired' => $this->end_at && $this->end_at->isPast(),
            'remaining_time' => $this->getRemainingTime(),
            // 'created_at' => $this->created_at?->format('Y-m-d'),
        ];
    }

    /**
     * Get remaining time until offer expires
     *
     * @return array|null
     */
    protected function getRemainingTime(): ?array
    {
        if (!$this->end_at || $this->end_at->isPast()) {
            return null;
        }

        $now = now();
        $diff = $now->diff($this->end_at);

        // If more than 1 day remaining, show days
        if ($diff->days > 0) {
            return [
                'value' => $diff->days,
                'unit' => $diff->days === 1 ? 'day' : 'days',
                'formatted' => $diff->days . ' ' . ($diff->days === 1 ? trans('day') : trans('days')),
            ];
        }

        // If less than 1 day, show hours
        $hours = $diff->h;
        return [
            'value' => $hours,
            'unit' => $hours === 1 ? 'hour' : 'hours',
            'formatted' => $hours . ' ' . ($hours === 1 ? trans('hour') : trans('hours')),
        ];
    }
}
