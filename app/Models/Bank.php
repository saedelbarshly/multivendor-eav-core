<?php

namespace App\Models;

use App\Enums\BankVerificationStatus;
use Illuminate\Database\Eloquent\Model;

class Bank extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];
    
    protected $casts = [
        'is_default' => 'boolean',
        'verification_status' => BankVerificationStatus::class,
    ];

    /**
     * Get the user that owns the bank account
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope to filter by verification status
     */
    public function scopeVerified($query)
    {
        return $query->where('verification_status', BankVerificationStatus::VERIFIED);
    }

    /**
     * Scope to filter by pending status
     */
    public function scopePending($query)
    {
        return $query->where('verification_status', BankVerificationStatus::PENDING);
    }

    /**
     * Scope to filter by rejected status
     */
    public function scopeRejected($query)
    {
        return $query->where('verification_status', BankVerificationStatus::REJECTED);
    }

    /**
     * Scope to get default bank account
     */
    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    /**
     * Check if bank account is verified
     */
    public function isVerified(): bool
    {
        return $this->verification_status === BankVerificationStatus::VERIFIED;
    }

    /**
     * Check if bank account is pending
     */
    public function isPending(): bool
    {
        return $this->verification_status === BankVerificationStatus::PENDING;
    }

    /**
     * Check if bank account is rejected
     */
    public function isRejected(): bool
    {
        return $this->verification_status === BankVerificationStatus::REJECTED;
    }

    /**
     * Mark bank account as verified
     */
    public function markAsVerified()
    {
        $this->update([
            'verification_status' => BankVerificationStatus::VERIFIED,
            'rejection_reason' => null,
        ]);
    }

    /**
     * Mark bank account as rejected
     */
    public function markAsRejected(string $reason)
    {
        $this->update([
            'verification_status' => BankVerificationStatus::REJECTED,
            'rejection_reason' => $reason,
        ]);
    }

    /**
     * Set as default bank account
     */
    public function setAsDefault()
    {
        // Remove default from other bank accounts of the same user
        static::where('user_id', $this->user_id)
            ->where('id', '!=', $this->id)
            ->update(['is_default' => false]);

        $this->update(['is_default' => true]);
    }
}
