<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\UpdateRequest;

use App\Filter\ProfileUpdateRequestFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Vendor\Profile\ProfileUpdateRequestRequest;
use App\Http\Resources\Api\Dashboard\Vendor\ProfileUpdateRequest\ProfileUpdateRequestDetailsResource;
use App\Http\Resources\Api\Dashboard\Vendor\ProfileUpdateRequest\ProfileUpdateRequestResource;
use App\Models\ProfileUpdateRequest;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use Illuminate\Support\Facades\DB;

class ProfileUpdateRequestController extends Controller
{
    /**
     * Display a listing of vendor's profile update requests.
     */
    public function index(ProfileUpdateRequestFilter $filter)
    {
        $requests = ProfileUpdateRequest::query()
            ->where('vendor_id', auth()->id())
            ->filter($filter)
            ->latest()
            ->paginate(request('per_page', 15));

        ProfileUpdateRequestResource::wrap('profile_update_requests');
        return json(
            ProfileUpdateRequestResource::collection($requests)->response()->getData(true),
            __('Profile update requests retrieved successfully')
        );
    }

    /**
     * Display the specified profile update request.
     */
    public function show($id)
    {
        $profileUpdateRequest = ProfileUpdateRequest::where('id', $id)
            ->where('vendor_id', auth()->id())
            ->firstOrFail();

        return json(
            new ProfileUpdateRequestDetailsResource($profileUpdateRequest),
            __('Profile update request retrieved successfully')
        );
    }

    /**
     * Store a newly created profile update request.
     */
    public function store(ProfileUpdateRequestRequest $request)
    {
        DB::beginTransaction();
        try {
            // Check if vendor has a pending request
            $pendingRequest = ProfileUpdateRequest::where('vendor_id', auth()->id())
                ->where('status', 'pending')
                ->first();

            if ($pendingRequest) {
                return json(null, __('You already have a pending profile update request.'), 'fail', 400);
            }

            // Prepare profile data - only include fields that are provided
            $profileData = [];

            // Add fields only if they are present in the request
            if ($request->has('logo')) {
                $profileData['logo'] = $request->logo;
            }

            if ($request->has('commercial_register_number')) {
                $profileData['commercial_register_number'] = $request->commercial_register_number;
            }

            if ($request->has('commercial_register_file')) {
                $profileData['commercial_register_file'] = $request->commercial_register_file;
            }

            if ($request->has('billing_type')) {
                $profileData['billing_type'] = $request->billing_type;
            }

            if ($request->has('email')) {
                $profileData['email'] = $request->email;
            }

            // Add translations only if provided
            $translations = [];
            foreach (config('translatable.locales') as $locale) {
                if ($request->has($locale)) {
                    $translations[$locale] = [
                        'name'        => $request->input("{$locale}.name"),
                        'description' => $request->input("{$locale}.description"),
                    ];
                }
            }

            if (!empty($translations)) {
                $profileData['translations'] = $translations;
            }

            // Prepare location data
            $locationData = null;
            if ($request->has('location')) {
                $locationData = $request->location;
            }

            // Create the request
            $profileUpdateRequest = ProfileUpdateRequest::create([
                'vendor_id'     => auth()->id(),
                'profile_data'  => $profileData,
                'location_data' => $locationData,
                'status'        => 'pending',
            ]);

            // Send notification to supervisors
            $supervisors = supervisors();
            notifySafely($supervisors, notification: new GeneralNotification(
                NotificationMessages::adminProfileUpdateRequest($profileUpdateRequest)
            ));

            DB::commit();

            return json(
                new ProfileUpdateRequestDetailsResource($profileUpdateRequest),
                __('Profile update request submitted successfully'),
                'success',
                201
            );
        } catch (\Exception $e) {
            DB::rollBack();
            return json(null, __('Something went wrong, please try again'), 'fail', 500);
        }
    }

    /**
     * Remove the specified profile update request.
     */
    public function destroy($id)
    {
        $profileUpdateRequest = ProfileUpdateRequest::where('id', $id)
            ->where('vendor_id', auth()->id())
            ->firstOrFail();

        try {
            $profileUpdateRequest->delete();

            return json(null, __('Profile update request deleted successfully'));
        } catch (\Exception $e) {
            return json(null, __('Something went wrong, please try again'), 'fail', 500);
        }
    }
}
