<?php

namespace App\Traits;

use App\Models\FeatureValue;
use App\Models\Variant;

/**
 * Feature checks shared by the admin and vendor product and variant requests.
 */
trait ValidatesVariantFeatures
{
    /**
     * Each value must belong to the feature it is sent with.
     *
     * @param array<string, array> $features Keyed by the input path of each row, so the error points to the right field
     */
    protected function validateFeatureValues($validator, array $features): void
    {
        $owners = FeatureValue::query()
            ->whereIn('id', array_column($features, 'feature_value_id'))
            ->toBase()
            ->pluck('feature_id', 'id');

        foreach ($features as $path => $feature) {
            $owner = $owners[$feature['feature_value_id']] ?? null;

            // A value that does not exist is already reported by the "exists" rule
            if ($owner !== null && (int) $owner !== (int) $feature['feature_id']) {
                $validator->errors()->add(
                    "$path.feature_value_id",
                    __('The selected value does not belong to this feature.')
                );
            }
        }
    }

    /**
     * No other variant of the product may have exactly the same features and values.
     */
    protected function validateUniqueFeatureCombination($validator, array $features): void
    {
        $productId = $this->route('product')->id ?? $this->input('product_id');
        $currentVariant = $this->route('variant');

        $query = Variant::where('product_id', $productId)
            ->has('variantFeatures', '=', count($features));

        // Every feature is its own row, so each one needs its own condition
        foreach ($features as $feature) {
            $query->whereHas('variantFeatures', function ($q) use ($feature) {
                $q->where('feature_id', $feature['feature_id'])
                    ->where('feature_value_id', $feature['feature_value_id']);
            });
        }

        if ($currentVariant) {
            $query->where('id', '!=', $currentVariant->id);
        }

        if ($query->exists()) {
            $validator->errors()->add(
                'features',
                __('A variant with this feature combination already exists for this product.')
            );
        }
    }
}
