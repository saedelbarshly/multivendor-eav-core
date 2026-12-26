<?php

namespace App\Http\Controllers\Api\App\Client\Product;

use App\Models\User;
use App\Models\Guest;
use App\Http\Controllers\Controller;
use App\Services\App\FavoriteService;
use App\Http\Requests\Api\App\Product\FavoriteFilterRequest;
use App\Http\Requests\Api\App\Product\FavoriteRequest;

class FavoriteController extends Controller
{
    private User|Guest $user;

    public function __construct(
        private readonly FavoriteService $favoriteService
    ) {
        $this->user = User::getUserOrGuest();
    }

    public function index(FavoriteFilterRequest $request)
    {
        $data = $this->favoriteService->handle(
            $this->user,
            $request->validated()['filters'] ?? []
        );

        return json($data, trans('Favorites retrieved successfully'));
    }

    public function store(FavoriteRequest $request)
    {
        $result = $this->favoriteService->store(
            $this->user,
            $request->favoritable_id,
            $request->favoritable_type
        );

        if ($result['action'] === 'removed') {
            return json(null, trans('Removed from favorites.'));
        } else {
            return json([
                'id'   => $result['favorite']->id,
                'type' => $result['favorite']->favoritable_type,
            ], trans('Added to favorites.'));
        }
    }

    public function removeOne(FavoriteRequest $request)
    {
        $this->favoriteService->removeOne(
            $this->user,
            $request->favoritable_id,
            $request->favoritable_type
        );

        return json(null, trans('Item removed from favorites.'));
    }

    public function destroy()
    {
        $this->favoriteService->destroy($this->user);

        return json(null, trans('All items removed from favorites.'));
    }
}
