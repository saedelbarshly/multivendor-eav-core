<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Rate;

use App\Filter\RateFilter;
use App\Models\Rate;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Admin\Rate\RatingResource;

class RatingController extends Controller
{
    public function index(RateFilter $filter)
    {
        $rates = Rate::with('user', 'rateable')
            ->filter($filter)
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        RatingResource::wrap('ratings');
        return json(RatingResource::collection($rates)->response()->getData(true), __('Rates retrieved successfully'));
    }

    public function update($id)
    {
        $rate = Rate::findOrFail($id);
        $rate->is_published = !$rate->is_published;
        $rate->save();
        return json(RatingResource::make($rate), $rate->is_published ? __('Rate published successfully') : __('Rate unpublished successfully'));
    }

    public function destroy($id)
    {
        $rate = Rate::findOrFail($id);
        $rate->delete();
        return json(null, __('Rate deleted successfully'));
    }
}
