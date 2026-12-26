<?php

namespace App\Http\Controllers\Api\App\Client\Search;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\App\Search\SearchResource;
use App\Models\Search;
use App\Models\User;

class SearchController extends Controller
{
    protected $user;
    public function __construct()
    {
        $this->user = User::getUserOrGuest();
    }

   public function index()
{
    $keyword = request('filters.keyword');

    $query = $this->user->search();

    if ($keyword) {
        $query->where('keyword', 'LIKE', "%{$keyword}%");
    }

    $search = $query->latest()->get();

    return json(SearchResource::collection($search), trans('Searches retrieved successfully'));
}

    public function deleteOne($id)
    {
        $search = Search::findOrFail($id);
        $search->delete();
        return json(null, trans('Keyword removed successfully'));
    }

    public function delete()
    {
        $this->user->search()->delete();
        return json(null,trans('Keywords removed successfully'));
    }
}
