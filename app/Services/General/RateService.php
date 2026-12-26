<?php

namespace App\Services\General;

use App\Models\User;
use App\Models\Product;
use App\Http\Resources\Api\App\Rate\RateResource;

class RateService
{

    public function showRates(string $type, int $id): array
    {
        $model = $this->getRatableModel($type, $id);

        if (!$model) {
            return ['error' => 'Invalid type or ID'];
        }

        return $this->getRateStatistics($model, null, true);
    }

    private function getRatableModel(string $type, int $id)
    {
        return match ($type) {
            'product' => Product::loadRelations()->find($id),
            'vendor' => User::find($id),
            'driver' => User::find($id),
            default => null,
        };
    }

    private function getRateStatistics($model, ?int $commentLimit = null, bool $paginate = true): array
    {
        $ratings = [5, 4, 3, 2, 1];

        // Get comments
        $commentsQuery = $model->ratings();
        $comments = $paginate
            ? $commentsQuery->paginate(10)
            : $commentsQuery->take($commentLimit ?? 5)->get();

        // Get total rate count
        $totalRate = $model->ratings()->count();

        // Get rate counts grouped by rating
        $rateCounts = $model->ratings()
            ->selectRaw('rating, COUNT(*) as count')
            ->whereIn('rating', $ratings)
            ->groupBy('rating')
            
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
        $averageRating = round($model->ratings()->avg('rating') ?? 0, 2);

        return [
            'comments' => RateResource::collection($comments),
            'rates' => $rates,
            'averageRating' => $averageRating,
            'totalRate' => $totalRate,
        ];
    }
}
