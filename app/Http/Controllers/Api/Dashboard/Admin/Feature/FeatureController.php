<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Feature;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Admin\Feature\FeatureRequest;
use App\Http\Resources\Api\Dashboard\Admin\Featuer\SimpleFeatureResource;
use App\Models\Feature;
use Illuminate\Support\Facades\DB;

class FeatureController extends BaseApiController
{
    public function __construct()
    {
        parent::__construct(Feature::class, SimpleFeatureResource::class, SimpleFeatureResource::class, FeatureRequest::class);
    }

    /**
     * Delete a specific feature by ID.
     * Prevent deletion if feature is linked to product variants.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        $feature = Feature::findOrFail($id);
        
        try {
            // Check if feature is linked to any product variants
            $variantCount = DB::table('variant_features')
                ->where('feature_id', $id)
                ->count();
            
            if ($variantCount > 0) {
                return $this->errorResponse(
                    [], 
                    trans('Cannot delete this feature because it is linked to :count product variant(s)', ['count' => $variantCount]), 
                    422
                );
            }
            
            $feature->delete();
            return $this->successResponse([], trans('Record deleted successfully'), 200);
        } catch (\Exception $e) {
            return $this->errorResponse([], trans('An error occurred: ' . $e->getMessage()), 500);
        }
    }

    public function syncRelation($model)
    {
        // Get existing feature value IDs
        $existingFeatureValueIds = $model->featureValues()->pluck('id')->toArray();

        // Track which feature values we've processed
        $processedFeatureValueIds = [];

        foreach (request()->feature_values as $valueData) {
            if (isset($valueData['id']) && $valueData['id']) {
                // Update existing feature value
                $featureValue = $model->featureValues()->find($valueData['id']);
                if ($featureValue) {
                    $featureValue->update([
                        'is_active' => true,  // Default to active
                        'hex_color' => $valueData['hex_color'] ?? null,
                    ]);

                    // Update translations
                    foreach (config('translatable.locales') as $locale) {
                        if (isset($valueData[$locale])) {
                            $featureValue->translations()->updateOrCreate(
                                ['locale' => $locale],
                                ['value' => $valueData[$locale]['value']]
                            );
                        }
                    }

                    $processedFeatureValueIds[] = $featureValue->id;
                }
            } else {
                // This is a new feature value (no ID or ID is null/empty)
                $newFeature = $model->featureValues()->create([
                    'is_active' => true,  // Default to active
                    'hex_color' => $valueData['hex_color'] ?? null,
                ]);

                foreach (config('translatable.locales') as $locale) {
                    if (isset($valueData[$locale])) {
                        $newFeature->translations()->create([
                            'locale' => $locale,
                            'value' => $valueData[$locale]['value']
                        ]);
                    }
                }

                $processedFeatureValueIds[] = $newFeature->id;
            }
        }

        // Delete features that don't exist in the request
        $valuesToDelete = array_diff($existingFeatureValueIds, $processedFeatureValueIds);
        if (!empty($valuesToDelete)) {
            $model->featureValues()->whereIn('id', $valuesToDelete)->delete();
        }
    }
}
