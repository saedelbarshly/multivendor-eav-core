<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\User;

use App\Models\ProfileUpdateRequest;
use App\Filter\ProfileUpdateRequestFilter;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Admin\ProfileUpdateRequest\ProfileUpdateRequestResource;
use App\Http\Resources\Api\Dashboard\Admin\ProfileUpdateRequest\ProfileUpdateRequestDetailsResource;

class ProfileUpdateRequestController extends Controller
{
    /**
     * Display a listing of profile update requests.
     */
    public function index(ProfileUpdateRequestFilter $filter)
    {
        $requests = ProfileUpdateRequest::query()
            ->with(['vendor.merchant.translations'])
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
        $profileUpdateRequest = ProfileUpdateRequest::with(['vendor.merchant.translations', 'vendor.location'])
            ->findOrFail($id);

        return json(
            new ProfileUpdateRequestDetailsResource($profileUpdateRequest),
            __('Profile update request retrieved successfully')
        );
    }

    /**
     * Approve the profile update request.
     */
    public function approve($id)
    {
        $profileUpdateRequest = ProfileUpdateRequest::findOrFail($id);

        if ($profileUpdateRequest->status->value !== 'pending') {
            return json(null, __('This request has already been processed.'), 'fail', 400);
        }

        try {
            $profileUpdateRequest->approve();

            return json(
                new ProfileUpdateRequestDetailsResource($profileUpdateRequest->fresh()),
                __('Profile update request approved successfully.')
            );
        } catch (\Exception $e) {
            return json(null, $e->getMessage(), 'fail', 500);
        }
    }

    /**
     * Reject the profile update request.
     */
    public function reject(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ]);

        $profileUpdateRequest = ProfileUpdateRequest::findOrFail($id);

        if ($profileUpdateRequest->status->value !== 'pending') {
            return json(null, __('This request has already been processed.'), 'fail', 400);
        }

        try {
            $profileUpdateRequest->reject($request->reason);

            return json(
                new ProfileUpdateRequestDetailsResource($profileUpdateRequest->fresh()),
                __('Profile update request rejected successfully.')
            );
        } catch (\Exception $e) {
            return json(null, $e->getMessage(), 'fail', 500);
        }
    }

    /**
     * Remove the specified profile update request.
     */
    public function destroy($id)
    {
        $profileUpdateRequest = ProfileUpdateRequest::findOrFail($id);

        // Admin cannot delete pending requests
        if ($profileUpdateRequest->status->value === 'pending') {
            return json(null, __('Cannot delete pending requests. Please approve or reject first.'), 'fail', 400);
        }

        try {
            $profileUpdateRequest->delete();

            return json(null, __('Profile update request deleted successfully.'));
        } catch (\Exception $e) {
            return json(null, $e->getMessage(), 'fail', 500);
        }
    }
}
