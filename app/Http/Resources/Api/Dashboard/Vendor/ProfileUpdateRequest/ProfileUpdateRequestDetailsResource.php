<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\ProfileUpdateRequest;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Media\Models\Media;

class ProfileUpdateRequestDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'profile_data'  => $this->formatProfileData($this->profile_data),
            'status'        => $this->status->value,
            'admin_note'    => $this->admin_note,
            'created_at'    => $this->created_at?->format('Y-m-d'),
        ];
    }

    /**
     * Format profile data to include media URLs
     */
    private function formatProfileData($profileData)
    {
        if (!$profileData) {
            return null;
        }

        $formatted = $profileData;

        // Convert logo ID to media object with URL
        if (isset($profileData['logo'])) {
            $formatted['logo'] = $this->getMediaData($profileData['logo']);
        }

        // Convert commercial_register_file ID to media object with URL
        if (isset($profileData['commercial_register_file'])) {
            $formatted['commercial_register_file'] = $this->getMediaData($profileData['commercial_register_file']);
        }

        return $formatted;
    }

    /**
     * Get media data with URL from media ID
     */
    private function getMediaData($mediaId)
    {
        if (!$mediaId) {
            return null;
        }

        $media = Media::find($mediaId);

        if (!$media) {
            return null;
        }

        return [
            'id'   => $media->id,
            'path' => asset('storage/' . trim($media->path, '/') . '/' . $media->name),
            'type' => $media->type,
            'name' => $media->name,
        ];
    }
}
