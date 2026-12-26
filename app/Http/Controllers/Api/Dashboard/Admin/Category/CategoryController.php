<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Category;

use App\Filter\CategoryFilter;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\Dashboard\Admin\Category\CategoryRequest;
use App\Http\Resources\Api\Dashboard\Admin\Category\CategoryDetailsResource;
use App\Http\Resources\Api\Dashboard\Admin\Category\CategoryResource;
use App\Models\Category;

class CategoryController extends BaseApiController
{
    public function __construct()
    {
        parent::__construct(Category::class, CategoryResource::class, CategoryDetailsResource::class, CategoryRequest::class);
    }

        /**
     * Get all categories with filtering support
     */
    public function index()
    {
        try {
            $filter = resolve(CategoryFilter::class);
            $perPage = request()->input('perPage', 15);
            $page = request()->input('page', 1);
            
            $categories = Category::query()
                ->filter($filter)
                ->latest()
                ->paginate($perPage, ['*'], 'page', $page);

            CategoryResource::wrap('categories');
            $data = CategoryResource::collection($categories)->response()->getData(true);

            return $this->successResponse($data, 'Records retrieved successfully');
        } catch (\Exception $e) {
            return $this->errorResponse([], 'An error occurred: ' . $e->getMessage(), 500);
        }
    }

    public function toggleReturnable($id)
    {
        return $this->toggle($id, 'is_returnable');
    }

    public function toggleTaxable($id)
    {
        return $this->toggle($id, 'is_taxable');
    }

    /**
     * Delete a category - Override to prevent deletion if category is linked to products
     */
    public function destroy($id)
    {
        $category = Category::findOrFail($id);

        // Check if category is used as main category in any products
        $hasProducts = $category->products()->exists();

        if ($hasProducts) {
            return json(null, trans('Cannot delete category linked to products'), 'error', 400);
        }

        // Check if category is used as subcategory in any products
        $hasSubProducts = $category->subProducts()->exists();

        if ($hasSubProducts) {
            return json(null, trans('Cannot delete category linked to products as subcategory'), 'error', 400);
        }

        // If no restrictions, proceed with deletion
        try {
            $category->delete();
            return json([], trans('Record deleted successfully'), 'success', 200);
        } catch (\Exception $e) {
            return json(null, trans('An error occurred: ' . $e->getMessage()), 'error', 500);
        }
    }
}
