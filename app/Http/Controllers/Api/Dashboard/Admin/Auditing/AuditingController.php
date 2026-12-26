<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Auditing;

use App\Models\Activity;
use App\Filter\ActivityFilter;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Admin\Activity\ActivityResource;

class AuditingController extends Controller
{
    public function index(ActivityFilter $filter)
    {
        $activities = Activity::filter($filter)->orderByDesc('created_at')->paginate(20);
        ActivityResource::wrap('activities');
        return json(ActivityResource::collection($activities)->response()->getData(true), trans('Retrieved successfully'), 'success', 200);
    }

    public function show($id)
    {
        $activity = Activity::findOrFail($id);
        return json(ActivityResource::make($activity), trans('Retrieved successfully'), 'success', 200);
    }

    public function delete($id)
    {
        $activity = Activity::findOrFail($id);
        $activity->delete();
        return json(null, trans('Deleted successfully'), 'success', 200);
    }

    public function getModel()
    {
        $models = Activity::query()
            ->select('model')
            ->whereNotNull('model')
            ->distinct()
            ->orderBy('model')
            ->pluck('model');

        return json($models, __('Retrieved successfully'), 'success', 200);
    }

}
