<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Offer;

use App\Models\Offer;
use App\Models\Product;
use App\Models\Variant;
use App\Filter\OfferFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use App\Http\Resources\Api\Dashboard\Vendor\Offer\OfferResource;
use App\Http\Resources\Api\Dashboard\Vendor\Offer\OfferDetailsResource;

class OfferController extends BaseApiController
{
    public function __construct()
    {
        parent::__construct(Offer::class, OfferResource::class, OfferDetailsResource::class);
    }

    /**
     * Get all offers for the authenticated vendor with filtering
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $vendorId = Auth::id();
        $offerFilter = resolve(OfferFilter::class);
        
        $offers = Offer::filter($offerFilter)
            ->whereHasMorph('model', [Product::class, Variant::class], function ($query, $type) use ($vendorId) {
                if ($type === Product::class) {
                    $query->where('user_id', $vendorId);
                    return;
                }

                $query->whereHas('product', function ($productQuery) use ($vendorId) {
                    $productQuery->where('user_id', $vendorId);
                    if ($keyword = request('filters.keyword')) {
                        $productQuery->whereHas('translations', function ($t) use ($keyword) {
                            $t->where('name', 'like', "%{$keyword}%");
                        });
                    }
                });
                
            })
            ->with([
                'model' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([
                        Product::class => ['user'],
                        Variant::class => ['product.user'],
                    ]);
                },
            ])
            ->latest()
            ->paginate(request()->per_page ?? 15);

        // Calculate statistics for vendor's offers
        $baseQuery = Offer::whereHasMorph('model', [Product::class, Variant::class], function ($query, $type) use ($vendorId) {
            if ($type === Product::class) {
                $query->where('user_id', $vendorId);
                return;
            }

            $query->whereHas('product', function ($productQuery) use ($vendorId) {
                $productQuery->where('user_id', $vendorId);
            });
        });

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('start_at')
                        ->orWhere('start_at', '<=', now());
                })
                ->where(function ($q) {
                    $q->whereNull('end_at')
                        ->orWhere('end_at', '>=', now());
                })
                ->count(),
            'not_active' => (clone $baseQuery)->where(function ($q) {
                $q->where('is_active', false)
                    ->orWhere(function ($query) {
                        $query->whereNotNull('end_at')
                            ->where('end_at', '<', now());
                    });
            })->count(),
        ];

        OfferResource::wrap('offers');
        $data = OfferResource::collection($offers)->additional($stats);

        return json($data->response()->getData(true), trans('success'), 200);
    }

    /**
     * Get a specific offer by ID (only if it belongs to the vendor)
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show($id): JsonResponse
    {
        $vendorId = Auth::id();
        
        $offer = Offer::whereHasMorph('model', [Product::class, Variant::class], function ($query, $type) use ($vendorId) {
            if ($type === Product::class) {
                $query->where('user_id', $vendorId);
                return;
            }

            $query->whereHas('product', function ($productQuery) use ($vendorId) {
                $productQuery->where('user_id', $vendorId);
            });
        })
        ->with([
            'model' => function (MorphTo $morphTo) {
                $morphTo->morphWith([
                    Product::class => ['category', 'brand'],
                    Variant::class => ['product.category', 'product.brand'],
                ]);
            },
        ])
        ->findOrFail($id);
        
        $data = new OfferDetailsResource($offer);
        
        return json($data, trans('Offer retrieved successfully'));
    }

    /**
     * Toggle offer active status (only for vendor's own offers)
     *
     * @param int $id
     * @return JsonResponse
     */
    public function toggleActive($id): JsonResponse
    {
        $vendorId = Auth::id();
        
        $offer = Offer::whereHasMorph('model', [Product::class, Variant::class], function ($query, $type) use ($vendorId) {
            if ($type === Product::class) {
                $query->where('user_id', $vendorId);
                return;
            }

            $query->whereHas('product', function ($productQuery) use ($vendorId) {
                $productQuery->where('user_id', $vendorId);
            });
        })->findOrFail($id);
        
        $offer->is_active = !$offer->is_active;
        $offer->save();
        $offer->refresh();

        return json(
            new OfferResource($offer),
            trans('Offer status updated successfully')
        );
    }

    /**
     * Deactivate an offer (only for vendor's own offers)
     *
     * @param int $id
     * @return JsonResponse
     */
    public function deactivate($id): JsonResponse
    {
        $vendorId = Auth::id();
        
        $offer = Offer::whereHasMorph('model', [Product::class, Variant::class], function ($query, $type) use ($vendorId) {
            if ($type === Product::class) {
                $query->where('user_id', $vendorId);
                return;
            }

            $query->whereHas('product', function ($productQuery) use ($vendorId) {
                $productQuery->where('user_id', $vendorId);
            });
        })->findOrFail($id);
        
        $offer->update(['is_active' => false]);
        
        return json(
            new OfferResource($offer),
            trans('Offer deactivated successfully')
        );
    }

    /**
     * Get offers statistics for the authenticated vendor
     *
     * @return JsonResponse
     */
    public function statistics(): JsonResponse
    {
        $vendorId = Auth::id();
        
        $baseQuery = Offer::whereHasMorph('model', [Product::class, Variant::class], function ($query, $type) use ($vendorId) {
            if ($type === Product::class) {
                $query->where('user_id', $vendorId);
                return;
            }

            $query->whereHas('product', function ($productQuery) use ($vendorId) {
                $productQuery->where('user_id', $vendorId);
            });
        });

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('start_at')
                        ->orWhere('start_at', '<=', now());
                })
                ->where(function ($q) {
                    $q->whereNull('end_at')
                        ->orWhere('end_at', '>=', now());
                })
                ->count(),
            'expired' => (clone $baseQuery)->where(function ($q) {
                $q->where('is_active', false)
                    ->orWhere(function ($query) {
                        $query->whereNotNull('end_at')
                            ->where('end_at', '<', now());
                    });
            })->count(),
            'upcoming' => (clone $baseQuery)->where('is_active', true)
                ->whereNotNull('start_at')
                ->where('start_at', '>', now())
                ->count(),
        ];

        return json($stats, trans('Statistics retrieved successfully'));
    }
}
