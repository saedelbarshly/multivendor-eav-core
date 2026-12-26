<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Offer;

use App\Models\Offer;
use App\Models\Product;
use App\Models\Variant;
use App\Filter\OfferFilter;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use App\Http\Resources\Api\Dashboard\Admin\Offer\OfferResource;
use App\Http\Resources\Api\Dashboard\Admin\Offer\OfferDetailsResource;

class OfferController extends BaseApiController
{
    public function __construct()
    {
        parent::__construct(Offer::class, OfferResource::class, OfferDetailsResource::class);
    }

    /**
     * Get all offers with filtering
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $offerFilter = resolve(OfferFilter::class);
        
        $offers = Offer::filter($offerFilter)
            ->with([
                'model' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([
                        Product::class => ['user.profile'],
                        Variant::class => ['product.user.profile'],
                    ]);
                },
            ])
            ->latest()
            ->paginate(request()->per_page ?? 15);

        // Calculate statistics
        $stats = [
            'total'      => Offer::count(),
            'active'     => Offer::active()->count(),
            'not_active' => Offer::where(function ($q) {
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
     * Get a specific offer by ID
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show($id): JsonResponse
    {
        $offer = Offer::with([
            'model' => function (MorphTo $morphTo) {
                $morphTo->morphWith([
                    Product::class => ['user', 'category', 'brand'],
                    Variant::class => ['product.user', 'product.category', 'product.brand'],
                ]);
            },
        ])->findOrFail($id);
        
        $data = new OfferDetailsResource($offer);
        
        return json($data, trans('Offer retrieved successfully'));
    }

    /**
     * Toggle offer active status
     *
     * @param int $id
     * @return JsonResponse
     */
    public function toggleActive($id): JsonResponse
    {
        return $this->toggle($id, 'is_active');
    }

    /**
     * Deactivate an offer
     *
     * @param int $id
     * @return JsonResponse
     */
    public function deactivate($id): JsonResponse
    {
        $offer = Offer::findOrFail($id);
        
        $offer->update(['is_active' => false]);
        
        return json(
            new OfferResource($offer),
            trans('Offer deactivated successfully')
        );
    }

    /**
     * Get offers statistics
     *
     * @return JsonResponse
     */
    public function statistics(): JsonResponse
    {
        $stats = [
            'total' => Offer::count(),
            'active' => Offer::active()->count(),
            'expired' => Offer::where(function ($q) {
                $q->where('is_active', false)
                    ->orWhere(function ($query) {
                        $query->whereNotNull('end_at')
                            ->where('end_at', '<', now());
                    });
            })->count(),
            'upcoming' => Offer::where('is_active', true)
                ->whereNotNull('start_at')
                ->where('start_at', '>', now())
                ->count(),
        ];

        return json($stats, trans('Statistics retrieved successfully'));
    }
}
