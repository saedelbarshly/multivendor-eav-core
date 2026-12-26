<?php

namespace App\Services\App;

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Http\Resources\Api\App\Product\SimpleProductResource;
use App\Http\Resources\Api\General\VendorResource;
use App\Models\Guest;

class FavoriteService
{
    public function handle(User|Guest $user, array $filters): array
    {
        $type = $filters['type'] ?? null;
        $id   = $filters['id']   ?? null;

        return [
            'favorite_count' => $this->favoriteCount($user),
            'vendor_count'   => $this->vendorCount($user),
            'category_count' => $this->productCount($user),

            'categories' => $this->categories($user),
            'vendors'    => $this->vendors($user, $type),
            'products'   => $this->products($user, $type, $id),
        ];
    }


    private function favoriteCount(User|Guest $user): int
    {
        return $user->favorites()->count();
    }

    private function vendorCount(User|Guest $user): int
    {
        return $user->favorites()
            ->where('favoritable_type', User::class)
            ->count();
    }

    private function productCount(User|Guest $user): int
    {
        return $user->favorites()
            ->where('favoritable_type', Product::class)
            ->whereHas('favoritable', function ($query) {
                $query->where('is_active', true);
            })
            ->count();
    }


    private function categories(User|Guest $user)
    {
        $isGuest = $user instanceof Guest;
        $userColumn = $isGuest ? 'guest_id' : 'user_id';
        
        return DB::table('categories')
            ->join('category_translations', 'categories.id', '=', 'category_translations.category_id')
            ->join('products', 'categories.id', '=', 'products.category_id')
            ->join('favorites', function ($join) use ($user, $userColumn) {
                $join->on('products.id', '=', 'favorites.favoritable_id')
                    ->where("favorites.{$userColumn}", $user->id)
                    ->where('favorites.favoritable_type', Product::class);
            })
            ->where('categories.level', 1)
            ->where('categories.is_active', true)
            ->where('products.is_active', true)
            ->where('category_translations.locale', app()->getLocale())
            ->select(
                'categories.id',
                'category_translations.name',
                DB::raw('COUNT(DISTINCT products.id) as product_count')
            )
            ->groupBy('categories.id', 'category_translations.name')
            ->get();
    }


    private function vendors(User|Guest $user, ?string $type)
    {
        if ($type !== 'vendor') {
            return [];
        }

        $isGuest = $user instanceof Guest;
        $userColumn = $isGuest ? 'guest_id' : 'user_id';

        return VendorResource::collection(
            User::whereIn('id', function ($query) use ($user, $userColumn) {
                $query->select('favoritable_id')
                    ->from('favorites')
                    ->where($userColumn, $user->id)
                    ->where('favoritable_type', User::class);
            })->get()
        );
    }


    private function products(User|Guest $user, ?string $type, ?int $categoryId)
    {
        // All tab
        if (is_null($type)) {
            return SimpleProductResource::collection(
                $user->favoriteProducts()->where('is_active', 1)
                ->whereRelation('category','is_active',1)
                ->whereRelation('subCategory','is_active',1)
                ->get()
            );
        }

        // Category selected
        if ($type === 'category' && $categoryId) {
            return SimpleProductResource::collection(
                $user->favoriteProducts()
                    ->where('category_id', $categoryId)
                    ->where('is_active', 1)
                    ->get()
            );
        }

        return [];
    }


    public function store(User|Guest $user, int $favoritableId, string $favoritableType)
    {
        $map = [
            'vendor'  => User::class,
            'product' => Product::class,
        ];

        $type = $map[strtolower($favoritableType)] ?? null;

        if (!$type) {
            throw new \InvalidArgumentException('Invalid favoritable type.');
        }

        $favorite = $user->favorites()->where([
            'favoritable_id'   => $favoritableId,
            'favoritable_type' => $type,
        ])->first();

        if ($favorite) {
            $favorite->delete();
            return ['action' => 'removed', 'favorite' => null];
        } else {
            $newFavorite = $user->favorites()->create([
                'favoritable_id'   => $favoritableId,
                'favoritable_type' => $type,
            ]);
            return ['action' => 'added', 'favorite' => $newFavorite];
        }
    }

    public function removeOne(User|Guest $user, int $favoritableId, string $favoritableType): int
    {
        $map = [
            'vendor'  => User::class,
            'product' => Product::class,
        ];

        return $user->favorites()->where([
            'favoritable_id'   => $favoritableId,
            'favoritable_type' => $map[strtolower($favoritableType)] ?? null,
        ])->delete();
    }

    public function destroy(User|Guest $user): int
    {
        return $user->favorites()->delete();
    }
}
