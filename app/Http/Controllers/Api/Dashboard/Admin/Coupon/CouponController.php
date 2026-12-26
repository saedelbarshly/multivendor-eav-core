<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Coupon;

use App\Models\Coupon;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\Dashboard\Admin\Coupon\CouponRequest;
use App\Http\Resources\Api\Dashboard\Admin\Coupon\CouponResource;
use App\Http\Resources\Api\Dashboard\Admin\Coupon\CouponDetailsResource;

class CouponController extends BaseApiController
{
    public function __construct()
    {
        parent::__construct(Coupon::class, CouponResource::class,CouponDetailsResource::class, CouponRequest::class);
    }

    /**
     * Override index to add keyword search for name and code
     */
    public function index()
    {
        try {
            $query = Coupon::query()->with(['applicable']);

            if ($filters = request()->input('filters')) {
                // Extract keyword from filters if present
                $keyword = $filters['keyword'] ?? null;
                unset($filters['keyword']);

                // Apply remaining filters as direct where clauses
                foreach ($filters as $field => $value) {
                    $query->where($field, $value);
                }

                // Handle keyword search for name (translatable) and code
                if ($keyword) {
                    $query->where(function ($q) use ($keyword) {
                        // Search in code field
                        $q->where('code', 'like', '%' . $keyword . '%')
                            // Search in translatable name field
                            ->orWhereHas('translations', function ($translationQuery) use ($keyword) {
                                $translationQuery->where('name', 'like', '%' . $keyword . '%');
                            });
                    });
                }
            }

            if ($conditions = request()->input('conditions')) {
                $this->applyConditions($query, $conditions);
            }

            if ($orderBy = request()->input('orderBy')) {
                $direction = request()->input('direction', 'asc');
                $query->orderBy($orderBy, $direction);
            }

            // Always paginate with default 15 per page
            $perPage = request()->input('perPage', 15);
            $page = request()->input('page', 1);
            $collections = $query->latest()->paginate($perPage, ['*'], 'page', $page);

            // Use resource and wrap with table name
            CouponResource::wrap('coupons');
            $data = CouponResource::collection($collections)->response()->getData(true);

            return $this->successResponse($data, 'Records retrieved successfully');
        } catch (\Exception $e) {
            return $this->errorResponse([], 'An error occurred: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Duplicate a coupon with a new code and adjusted dates
     */
    public function duplicate($id)
    {
        try {
            $originalCoupon = Coupon::with('translations')->findOrFail($id);
            
            // Calculate the period duration in days
            $startDate = $originalCoupon->start_at;
            $endDate = $originalCoupon->end_at;
            $periodDays = $startDate->diffInDays($endDate);
            
            // Determine new start date
            $now = now();
            if ($startDate->isFuture()) {
                // If original start date is in the future, keep the same dates
                $newStartDate = $startDate->copy();
                $newEndDate = $endDate->copy();
            } else {
                // If start date is in the past or today, start from tomorrow
                $newStartDate = $now->copy()->addDay()->startOfDay();
                $newEndDate = $newStartDate->copy()->addDays($periodDays)->endOfDay();
            }
            
            // Generate a new unique code (add suffix to original code)
            $baseCode = $originalCoupon->code;
            $newCode = $this->generateUniqueCode($baseCode);
            
            // Create the new coupon
            $newCoupon = $originalCoupon->replicate();
            $newCoupon->code = $newCode;
            $newCoupon->start_at = $newStartDate;
            $newCoupon->end_at = $newEndDate;
            $newCoupon->save();
            
            // Duplicate translations
            foreach ($originalCoupon->translations as $translation) {
                $newCoupon->translations()->create([
                    'locale' => $translation->locale,
                    'name' => $translation->name,
                    'description' => $translation->description,
                ]);
            }
            
            return $this->successResponse(
                new CouponDetailsResource($newCoupon),
                'Coupon duplicated successfully'
            );
        } catch (\Exception $e) {
            return $this->errorResponse([], 'An error occurred: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * Generate a unique coupon code based on the original code
     */
    private function generateUniqueCode(string $baseCode): string
    {
        $suffix = 1;
        $newCode = $baseCode;
        
        // Keep trying until we find a unique code
        while (Coupon::where('code', $newCode)->exists()) {
            // Add or increment numeric suffix
            if (preg_match('/^(.+?)(\d+)$/', $baseCode, $matches)) {
                // Code already has a number at the end
                $prefix = $matches[1];
                $number = (int)$matches[2] + $suffix;
                $newCode = $prefix . $number;
            } else {
                // Code doesn't have a number, add one
                $newCode = $baseCode . $suffix;
            }
            $suffix++;
            
            // Safety check to prevent infinite loop
            if ($suffix > 1000) {
                // Generate random suffix
                $newCode = $baseCode . '_' . substr(md5(uniqid()), 0, 6);
                break;
            }
        }
        
        return $newCode;
    }
}
