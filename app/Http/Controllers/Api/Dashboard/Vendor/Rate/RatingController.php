<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Rate;

use App\Models\Rate;
use App\Http\Controllers\Controller;
class RatingController extends Controller
{
    public function update($id)
    {
        $rate = Rate::findOrFail($id);
        $rate->is_published = !$rate->is_published;
        $rate->save();
        return json(null, $rate->is_published ? __('Rate published successfully') : __('Rate unpublished successfully'));
    }

    public function destroy($id)
    {
        $rate = Rate::findOrFail($id);
        $rate->delete();
        return json(null, __('Rate deleted successfully'));
    }
}
