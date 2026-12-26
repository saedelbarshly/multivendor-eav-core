<?php

namespace App\Services\App;

use App\Enums\InventoryType;
use App\Enums\UserType;
use App\Filter\ProductFilter;
use App\Http\Resources\Api\App\Coupon\CouponResource;
use App\Http\Resources\Api\App\Product\ShowProductResource;
use App\Http\Resources\Api\App\Product\SimpleProductResource;
use App\Http\Resources\Api\App\Rate\RateResource;
use App\Http\Resources\Api\General\SimpleCategoryResource;
use App\Http\Resources\Api\General\SimpleSliderResource;
use App\Http\Resources\Api\General\VendorResource;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Price;
use App\Models\Product;
use App\Models\Rate;
use App\Models\Slider;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ProductService
{
    private $user;
    public function __construct(private readonly CartService $cartService)
    {
        $this->user = User::getUserOrGuest();
    }

    /**
     * Build subquery to get the maximum discount from both product and variant offers
     * This considers offers on the product itself AND on any of its variants
     */
    private function buildMaxDiscountWithVariantsSubquery()
    {
        return Offer::select('offers.discount')
            ->where('offers.is_active', 1)
            ->where(function ($q) {
                $q->whereNull('offers.start_at')->orWhere('offers.start_at', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('offers.end_at')->orWhere('offers.end_at', '>=', now());
            })
            ->where(function ($q) {
                // Check for product-level offers OR variant-level offers
                $q->where(function ($subQ) {
                    // Product-level offers
                    $subQ->whereColumn('offers.model_id', 'products.id')
                        ->where('offers.model_type', Product::class);
                })->orWhere(function ($subQ) {
                    // Variant-level offers
                    $subQ->where('offers.model_type', Variant::class)
                        ->whereExists(function ($variantQ) {
                            $variantQ->select(DB::raw(1))
                                ->from('variants')
                                ->whereColumn('variants.id', 'offers.model_id')
                                ->whereColumn('variants.product_id', 'products.id');
                        });
                });
            })
            ->orderByDesc('offers.discount')
            ->limit(1);
    }
    /**
     * Home page data with sliders, categories, and products
     */
    public function home(): array
    {
        $sliders = Slider::active()->with('media')->orderBy('order')->get();
        $categories = Category::parent()->with('media')->get();

        $productsWithDiscount = Product::query()
            ->active()
            ->whereRelation('category','is_active',1)
            ->whereRelation('subCategory','is_active',1)
            ->withActiveOffer()
            ->addSelect([
                'max_discount' => $this->buildMaxDiscountWithVariantsSubquery()
            ])
            ->orderByDesc('max_discount')
            ->take(10)
            ->get();

        $products = $this->fillRemainingProducts($productsWithDiscount, 10);

        // Get best seller products (most sold)
        $productsBestSeller = Product::query()
            ->with(['media', 'brand.media'])
            ->active()
            ->whereRelation('category', 'is_active', 1)
            ->whereRelation('subCategory', 'is_active', 1)
            ->addSelect([
                'sold_quantity' => function ($query) {
                    $query->selectRaw('
                        COALESCE(SUM(CASE WHEN type = ? THEN quantity ELSE 0 END), 0) -
                        COALESCE(SUM(CASE WHEN type = ? THEN quantity ELSE 0 END), 0)
                    ', [InventoryType::SALE->value, InventoryType::RETURN->value])
                        ->from('inventory_movements')
                        ->whereColumn('inventory_movements.model_id', 'products.id')
                        ->where('inventory_movements.model_type', Product::class);
                }
            ])
            ->orderByDesc('sold_quantity')
            ->having('sold_quantity', '>', 0)
            ->take(10)
            ->get();

        // Get most rated products (highest average rating)
        $mostRatedProduct = Product::query()
            ->with(['media', 'brand.media'])
            ->active()
            // ->withCount(['ratings as ratings_count' => function ($query) {
            //     $query->published();
            // }])
            // ->withAvg(['ratings as avg_rating' => function ($query) {
            //     $query->published();
            // }], 'rating')
            // ->having('ratings_count', '>', 0)
            // ->orderByDesc('avg_rating')
            // ->orderByDesc('ratings_count')
            ->take(10)
            ->get();

        // Get most rated vendors (highest average rating)
        $mostRatedVendor = User::query()
            ->with('merchant.media')
            ->active()
            ->where('user_type', UserType::VENDOR)
            // ->withCount(['ratings as ratings_count' => function ($query) {
            //     $query->published();
            // }])
            // ->withAvg(['ratings as avg_rating' => function ($query) {
            //     $query->published();
            // }], 'rating')
            // ->having('ratings_count', '>', 0)
            // ->orderByDesc('avg_rating')
            // ->orderByDesc('ratings_count')
            ->take(10)
            ->get();

        // Get recommended products (flagged as is_recommended)
        $recommended = Product::query()
            ->with(['media', 'brand.media'])
            ->active()
            ->whereRelation('category','is_active',1)
            ->whereRelation('subCategory','is_active',1)
            ->where('is_recommended', true)
            ->take(10)
            ->get();

        $data = [
            'sliders'           => SimpleSliderResource::collection($sliders),
            'categories'        => SimpleCategoryResource::collection($categories),
            'most_rated_vendor' => VendorResource::collection($mostRatedVendor),
            'best_seller'       => SimpleProductResource::collection($productsBestSeller),
            'most_rated_product'=> SimpleProductResource::collection($mostRatedProduct),
            'recommended'       => SimpleProductResource::collection($recommended),
        ];

        // Only include offers for authenticated users
        // if ($this->user instanceof User) {
        //     $data['discounts'] = $this->getOffers();
        // }

        return $data;
    }

    /**
     * Get paginated products based on type and filter
     */
    public function index(): array
    {
        $type = request()->input('filters.type');
        $keyword = request()->input('filters.keyword');

        if ($keyword) {
            $this->user->search()->create(['keyword' => $keyword]);
        }

        // Handle most_rated_vendor type
        if ($type === 'most_rated_vendor') {
            $vendors = User::query()
                ->with('merchant.media')
                ->active()
                ->where('user_type', UserType::VENDOR)
                // ->withCount(['ratings as ratings_count' => function ($query) {
                //     $query->published();
                // }])
                // ->withAvg(['ratings as avg_rating' => function ($query) {
                //     $query->published();
                // }], 'rating')
                // ->having('ratings_count', '>', 0)
                // ->orderByDesc('avg_rating')
                // ->orderByDesc('ratings_count')
                ->paginate(10);

            VendorResource::wrap('vendors');
            return VendorResource::collection($vendors)
                ->response()
                ->getData(true);
        }

        // Handle products
        $products = $this->buildProductQuery($type)
            ->with(['media', 'brand.media'])
            ->filter(app(ProductFilter::class))
            ->paginate(10);

        SimpleProductResource::wrap('products');
        if ($type === 'category') {
            $response = SimpleProductResource::collection($products)->additional([
                'categories' => SimpleCategoryResource::collection(
                    Category::with('media')->where('parent_id', request()->input('filters.category'))->get()
                ),
            ]);
            return $response->response()->getData(true);
        } else {
            return SimpleProductResource::collection($products)
                ->response()
                ->getData(true);
        }
    }

    /**
     * Get filter data (vendors, brands, prices, rates) based on type and filter
     */
    public function filter(): array
    {
        $type = request()->input('filters.type');
        $id = request()->input('filters.id');

        $query = $this->buildProductQuery($type, $id);
        $products = $query->get();

        return $this->buildFilterData($products, $type);
    }

    /**
     * Show product or vendor details with ratings
     */
    public function show(string $type, int $id): array
    {
        $model = $this->getRatableModel($type, $id);

        if (!$model) {
            return ['error' => 'Invalid type or ID'];
        }

        $rateData = $this->getRateStatistics($model, 5);

        if ($type === 'product') {
            // Eager load only active variants for variant products
            $model->load(['variants' => function ($query) {
                $query->where('is_active', true);
            }]);

            $similarProducts = Product::query()
                ->with(['media', 'brand.media'])
                ->active()
                ->whereRelation('category', 'is_active', 1)
                ->whereRelation('subCategory', 'is_active', 1)
                ->where('category_id', $model->category_id)
                ->where('id', '!=', $model->id)
                ->latest('id')
                ->take(5)
                ->get();

            return [
                'product' => ShowProductResource::make($model),
                'rate' => $rateData,
                'similar_product' => SimpleProductResource::collection($similarProducts),
            ];
        }

        $sliders = Slider::active()->with('media')->where('vendor_id', $model->id)->orderBy('order')->take(5)->get();

        // For vendor
        $products = Product::active()->with(['media', 'brand.media'])->where('user_id', $id)->take(10)->get();

        return [
            'vendor' => VendorResource::make($model),
            'sliders' => SimpleSliderResource::collection($sliders),
            'category' => SimpleCategoryResource::collection($model->specialties),
            'products' => SimpleProductResource::collection($products),
            'rate' => $rateData,
            'similar_products' => 3
        ];
    }

    /**
     * Show all rates for a product or vendor
     */
    public function showRates(string $type, int $id): array
    {
        $model = $this->getRatableModel($type, $id);

        if (!$model) {
            return ['error' => 'Invalid type or ID'];
        }

        return $this->getRateStatistics($model, null, true);
    }

    // =====================================================
    // PRIVATE HELPER METHODS
    // =====================================================

    /**
     * Fill remaining products if count is less than required
     */
    private function fillRemainingProducts(Collection $existingProducts, int $targetCount): Collection
    {
        return $existingProducts;

        // this code to reming products
        // if ($existingProducts->count() >= $targetCount) {
        //     return $existingProducts;
        // }

        // $remaining = $targetCount - $existingProducts->count();
        // $avgPriceAfterDiscount = $existingProducts->avg('priceAfterDiscount') ?: 0;

        // $additionalProducts = Product::active()
        //     ->whereNotIn('id', $existingProducts->pluck('id'))
        //     ->orderByClosestPrice($avgPriceAfterDiscount)
        //     ->take($remaining)
        //     ->get();

        // return $existingProducts->merge($additionalProducts);
    }
    /**
     * Get available coupons/offers for authenticated user
     */
    private function getOffers()
    {
        $coupons = Coupon::query()
            ->active()
            ->orderBy('end_at', 'asc')
            ->take(5)
            ->get();

        return CouponResource::collection($coupons);
    }

    /**
     * Build product query based on type and optional ID
     */
    private function buildProductQuery(?string $type, ?int $id = null)
    {
        return match ($type) {
            'category' => Product::active()
                ->whereRelation('subCategory','is_active',1)
                ->when($id, fn($q) => $q->where('category_id', $id)),
            'offer' => Product::active()
                ->whereRelation('category','is_active',1)
                ->whereRelation('subCategory','is_active',1)
                ->withActiveOffer()
                ->addSelect([
                    'max_discount' => $this->buildMaxDiscountWithVariantsSubquery()
                ])
                ->orderByDesc('max_discount'),

            'best_seller' => Product::active()
                ->whereRelation('category', 'is_active', 1)
                ->whereRelation('subCategory', 'is_active', 1)
                ->addSelect([
                    'sold_quantity' => function ($query) {
                        $query->selectRaw('
                            COALESCE(SUM(CASE WHEN type = ? THEN quantity ELSE 0 END), 0) -
                            COALESCE(SUM(CASE WHEN type = ? THEN quantity ELSE 0 END), 0)
                        ', [InventoryType::SALE->value, InventoryType::RETURN->value])
                            ->from('inventory_movements')
                            ->whereColumn('inventory_movements.model_id', 'products.id')
                            ->where('inventory_movements.model_type', Product::class);
                    }
                ])
                ->orderByDesc('sold_quantity')
                ->having('sold_quantity', '>', 0),

            'vendor' => Product::active()
                ->whereRelation('category','is_active',1)
                ->whereRelation('subCategory','is_active',1)
                ->when($id, fn($q) => $q->where('user_id', $id)),

            'most_rated_product' => Product::active()
                ->whereRelation('category','is_active',1)
                ->whereRelation('subCategory','is_active',1)
                ->withCount(['ratings as ratings_count' => function ($query) {
                    $query->published();
                }])
                ->withAvg(['ratings as avg_rating' => function ($query) {
                    $query->published();
                }], 'rating')
                ->having('ratings_count', '>', 0)
                ->orderByDesc('avg_rating')
                ->orderByDesc('ratings_count'),

            'recommended' => Product::active()
                ->whereRelation('category','is_active',1)
                ->whereRelation('subCategory','is_active',1)
                ->where('is_recommended', true),

            default => Product::active(),
        };
    }

    /**
     * Build filter data from products collection
     */
    private function buildFilterData(Collection $products, string $type): array
    {
        $productIds = $products->pluck('id')->toArray();
        $userIds = $products->pluck('user_id')->toArray();

        $baseData = [
            'brands' => $this->getBrands($productIds),
            'prices' => $this->getPriceRange($productIds),
            'rate_count' => $this->getRateCount($productIds),
        ];

        return match ($type) {
            'category' => array_merge($baseData, [
                'category' => $this->getCategoryStructureForCategory($productIds),
                'vendors' => $this->getVendors($userIds),
            ]),

            'offer' => array_merge($baseData, [
                'category' => $this->getCategoryStructureForMultiple($productIds),
                'vendors' => $this->getVendors($userIds),
            ]),

            'vendor' => array_merge($baseData, [
                'category' => $this->getCategoryStructureForMultiple($productIds),
            ]),

            'most_rated_product' => array_merge($baseData, [
                'category' => $this->getCategoryStructureForMultiple($productIds),
                'vendors' => $this->getVendors($userIds),
            ]),

            'recommended' => array_merge($baseData, [
                'category' => $this->getCategoryStructureForMultiple($productIds),
                'vendors' => $this->getVendors($userIds),
            ]),

            default => array_merge($baseData, ['category' => []]),
        };
    }

    /**
     * Get vendors by user IDs
     */
    private function getVendors(array $userIds): \Illuminate\Support\Collection
    {
        return DB::table('users')
            ->select('id', 'name')
            ->whereIn('id', $userIds)
            ->distinct()
            ->get();
    }

    /**
     * Get rate count for products
     */
    private function getRateCount(array $productIds): int
    {
        return Rate::whereIn('rateable_id', $productIds)
            ->where('rateable_type', Product::class)
            ->published()
            ->count();
    }

    /**
     * Get brands with product count
     */
    private function getBrands(array $productIds): \Illuminate\Support\Collection
    {
        return DB::table('brands')
            ->join('brand_translations', 'brands.id', '=', 'brand_translations.brand_id')
            ->join('products', 'brands.id', '=', 'products.brand_id')
            ->whereIn('products.id', $productIds)
            ->where('brand_translations.locale', app()->getLocale())
            ->select(
                'brands.id',
                'brand_translations.name',
                DB::raw('COUNT(products.id) as product_count')
            )
            ->groupBy('brands.id', 'brand_translations.name')
            ->get();
    }

    /**
     * Get price range (min and max) for products
     * Handles both simple products and variant products using polymorphic relationships
     */
    private function getPriceRange(array $productIds)
    {
        // Get variant IDs for the given products
        $variantIds = DB::table('variants')
            ->whereIn('product_id', $productIds)
            ->pluck('id')
            ->toArray();

        // Query prices for both products and their variants
        return Price::where('is_active', true)
            ->where(function ($query) use ($productIds, $variantIds) {
                // Prices directly on products (simple products)
                $query->where(function ($q) use ($productIds) {
                    $q->where('model_type', Product::class)
                        ->whereIn('model_id', $productIds);
                })
                    // Prices on variants (variant products)
                    ->orWhere(function ($q) use ($variantIds) {
                        $q->where('model_type', Variant::class)
                            ->whereIn('model_id', $variantIds);
                    });
            })
            ->selectRaw('ROUND(MIN(price), 2) as min_price, ROUND(MAX(price), 2) as max_price')
            ->first();
    }

    /**
     * Get category structure for single category view (main + subcategories)
     */
    private function getCategoryStructureForCategory(array $productIds)
    {
        // Get main category
        $parentCategory = DB::table('categories as parent')
            ->join('products', 'products.category_id', '=', 'parent.id')
            ->join('category_translations as pt', 'parent.id', '=', 'pt.category_id')
            ->where('parent.is_active',true)
            ->whereIn('products.id', $productIds)
            ->where('pt.locale', app()->getLocale())
            ->select('parent.id', 'pt.name')
            ->first();

        if (!$parentCategory) {
            return null;
        }

        // Get subcategories with product count
        $parentCategory->children = $this->getSubcategories($productIds, null);

        return $parentCategory;
    }

    /**
     * Get category structure for multiple categories (parents + children)
     */
    private function getCategoryStructureForMultiple(array $productIds): \Illuminate\Support\Collection
    {
        // Get parent categories
        $parents = DB::table('categories as parent')
            ->join('products', 'parent.id', '=', 'products.category_id')
            ->join('category_translations as pt', 'parent.id', '=', 'pt.category_id')
            ->where('parent.level', 1)
            ->where('parent.is_active',true)
            ->where('pt.locale', app()->getLocale())
            ->whereIn('products.id', $productIds)
            ->select('parent.id', 'pt.name')
            ->distinct()
            ->get();

        // Attach children to each parent
        return $parents->map(function ($parent) use ($productIds) {
            $parent->children = $this->getSubcategories($productIds, $parent->id);
            return $parent;
        });
    }

    /**
     * Get subcategories with product count
     */
    private function getSubcategories(array $productIds, ?int $parentId = null): \Illuminate\Support\Collection
    {
        $query = DB::table('categories as child')
            ->join('products', 'products.sub_category_id', '=', 'child.id')
            ->join('category_translations as ct', 'child.id', '=', 'ct.category_id')
            ->where('ct.locale', app()->getLocale())
            ->where('child.is_active', true)
            ->whereIn('products.id', $productIds);

        if ($parentId !== null) {
            $query->where('child.parent_id', $parentId);
        }

        return $query
            ->select(
                'child.id',
                'ct.name',
                DB::raw('COUNT(products.id) as product_count')
            )
            ->groupBy('child.id', 'ct.name')
            ->get();
    }

    /**
     * Get the ratable model (Product or User) based on type
     */
    private function getRatableModel(string $type, int $id)
    {
        return match ($type) {
            'product' => Product::loadRelations()->find($id),
            'vendor' => User::find($id),
            default => null,
        };
    }

    /**
     * Get rate statistics for a ratable model
     */
    private function getRateStatistics($model, ?int $commentLimit = null, bool $paginate = false): array
    {
        $ratings = [5, 4, 3, 2, 1];

        // Get comments
        $commentsQuery = $model->ratings()->published();
        $comments = $paginate
            ? $commentsQuery->paginate(10)
            : $commentsQuery->take($commentLimit ?? 5)->get();

        // Get total rate count
        $totalRate = $model->ratings()->published()->count();

        // Get rate counts grouped by rating
        $rateCounts = $model->ratings()
            ->selectRaw('rating, COUNT(*) as count')
            ->whereIn('rating', $ratings)
            ->groupBy('rating')
            ->published()
            ->pluck('count', 'rating')
            ->toArray();

        // Calculate percentages
        $rates = collect($ratings)->map(function ($rate) use ($totalRate, $rateCounts) {
            $count = $rateCounts[$rate] ?? 0;
            return [
                'rate' => $rate,
                'count' => $count,
                'percentage' => $totalRate > 0 ? round(($count / $totalRate) * 100, 2) : 0,
            ];
        });

        // Calculate average rating
        $averageRating = round($model->ratings()->published()->avg('rating') ?? 0, 2);

        return [
            'comments' => $paginate ? RateResource::collection($comments)->response()->getData(true) : ['data' => RateResource::collection($comments)],
            'rates' => $rates,
            'averageRating' => $averageRating,
            'totalRate' => $totalRate,
        ];
    }
}
