<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Brand;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\Dashboard\Admin\Brand\BrandRequest;
use App\Http\Resources\Api\Dashboard\Admin\Brand\BrandDetailsResource;
use App\Http\Resources\Api\Dashboard\Admin\Brand\BrandResource;
use App\Models\Brand;

class BrandController extends BaseApiController
{
    public function __construct()
    {
        parent::__construct(Brand::class, BrandResource::class,BrandDetailsResource::class, BrandRequest::class);
    }

    /**
     * Delete a specific brand by ID.
     * Prevents deletion if brand is linked with products.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        $brand = Brand::findOrFail($id);
        
        // Check if brand has any linked products
        if ($brand->products()->exists()) {
            return $this->errorResponse(
                [], 
                trans('Cannot delete brand. It is linked with one or more products.'), 
                422
            );
        }
        
        try {
            $brand->delete();
            return $this->successResponse([], trans('Record deleted successfully'), 200);
        } catch (\Exception $e) {
            return $this->errorResponse([], trans('An error occurred: ' . $e->getMessage()), 500);
        }
    }
}
