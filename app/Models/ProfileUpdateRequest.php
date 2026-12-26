<?php

namespace App\Models;

use App\Enums\ProfileUpdateRequestStatus;
use App\Filter\ProfileUpdateRequestFilter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileUpdateRequest extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'profile_data'  => 'array',
        'location_data' => 'array',
        'status'        => ProfileUpdateRequestStatus::class,
    ];
    //scopes
    public function scopeFilter($query, ProfileUpdateRequestFilter $filter)
    {
        return $filter->apply($query);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function approve(): void
    {
        $this->update(['status' => ProfileUpdateRequestStatus::APPROVED]);
        
        // Update vendor profile
        $vendor = $this->vendor;
        $merchant = $vendor->merchant;
        
        if ($merchant && $this->profile_data) {
            // Prepare data for update
            $updateData = [];
            
            // Add commercial register number if present
            if (isset($this->profile_data['commercial_register_number'])) {
                $updateData['commercial_register_number'] = $this->profile_data['commercial_register_number'];
            }
            
            // Add billing type if present
            if (isset($this->profile_data['billing_type'])) {
                $updateData['billing_type'] = $this->profile_data['billing_type'];
            }
            
            // Update merchant basic data
            if (!empty($updateData)) {
                $merchant->update($updateData);
            }
            
            // Manually attach media files
            if (isset($this->profile_data['logo'])) {
                $merchant->syncMedia($this->profile_data['logo'], 'logo');
            }
            
            if (isset($this->profile_data['commercial_register_file'])) {
                $merchant->syncMedia($this->profile_data['commercial_register_file'], 'commercial_register_file');
            }
            
            // Update translations
            if (isset($this->profile_data['translations'])) {
                foreach ($this->profile_data['translations'] as $locale => $translation) {
                    $merchant->translateOrNew($locale)->name = $translation['name'] ?? null;
                    $merchant->translateOrNew($locale)->description = $translation['description'] ?? null;
                }
                $merchant->save();
            }
        }
        
        // Update email if present
        if (isset($this->profile_data['email'])) {
            $newEmail = $this->profile_data['email'];
            $oldEmail = $vendor->email;
            
            // Only update if email actually changed
            if ($newEmail !== $oldEmail) {
                $vendor->update([
                    'email' => $newEmail,
                    'email_verified_at' => now(), // Reset email verification
                ]);
                
                // Delete any existing email verification records for the old email
                $vendor->authenticationVerifications()
                    ->where('auth_type', 'email')
                    ->where('auth', $oldEmail)
                    ->delete();
            }
        }
        
        // Update or create location
        if ($this->location_data) {
            $locationData = $this->location_data;
            
            if ($vendor->location) {
                $vendor->location->update($locationData);
            } else {
                $locationData['user_id'] = $vendor->id;
                Location::create($locationData);
            }
        }
        
        notifySafely($vendor, notification: new \App\Notifications\GeneralNotification(
            \App\Services\General\NotificationMessages::vendorProfileUpdateRequest($this)
        ));
    }

    public function reject(string $reason): void
    {
        $this->update([
            'status'     => ProfileUpdateRequestStatus::REJECTED,
            'admin_note' => $reason,
        ]);
        
        // Send notification to vendor
        notifySafely($this->vendor, notification: new \App\Notifications\GeneralNotification(
            \App\Services\General\NotificationMessages::vendorProfileUpdateRequest($this)
        ));
    }
}
