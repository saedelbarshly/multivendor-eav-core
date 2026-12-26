<?php

namespace App\Http\Controllers\Api\App\Driver\Location;

use App\Models\Location;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\App\Location\LocationRequest;
use App\Http\Resources\Api\App\Location\LocationResource;

class LocationController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $locations = Location::where('user_id', auth('api')->id())->get();
        return json(LocationResource::collection($locations), trans('Locations retrieved successfully'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\Api\App\Location\LocationRequest  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(LocationRequest $request)
    {
        if ($request->is_default == 1) {
            $this->resetDefaultLocation();
        }

        $location = Location::create($request->validated());
        return json(LocationResource::make($location), trans('Create Successfully'), 'success', 201);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $location = $this->findLocation($id);
        return json(LocationResource::make($location), trans('Location retrieved successfully'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\Api\App\Location\LocationRequest  $request
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(LocationRequest $request, $id)
    {
        $location = $this->findLocation($id);

        if ($request->is_default == 1) {
            $this->resetDefaultLocation($location->id);
        }

        $location->update($request->validated());

        return json(LocationResource::make($location), trans('Updated successfully'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        $location = $this->findLocation($id);

        if ($location->is_default == 1) {
            return json(null, trans('You can not delete default location'), 'error', 403);
        }

        $location->delete();
        return json(null, trans('Deleted successfully'));
    }

    /**
     * Set the specified location as default.
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function setDefault($id)
    {
        $location = $this->findLocation($id);

        $this->resetDefaultLocation($location->id);
        $location->update(['is_default' => 1]);

        return json(LocationResource::make($location), trans('Default Location Updated'));
    }

    /**
     * Find a location that belongs to the current driver.
     */
    private function findLocation($id): Location
    {
        return Location::where('user_id', auth('api')->id())->findOrFail($id);
    }

    /**
     * Reset all locations for the current user to not be default.
     *
     * Pass the location that is about to become the default. If it already is,
     * Eloquent sees no change to save, so it has to keep its value here.
     */
    private function resetDefaultLocation(?int $exceptId = null): void
    {
        Location::where('user_id', auth('api')->id())
            ->when($exceptId, fn($query) => $query->where('id', '!=', $exceptId))
            ->where('is_default', 1)
            ->update(['is_default' => 0]);
    }
}
