<?php

namespace App\Models;

use App\Enums\WithdrawalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Filter\WithdrawFilter;

class WithdrawalRequest extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'status' => WithdrawalStatus::class,
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public function scopeFilter($query, WithdrawFilter $filter)
    {
        return $filter->apply($query);
    }
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class, 'bank_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class, 'wallet_transaction_id');
    }

    public function isPending(): bool
    {
        return $this->status === WithdrawalStatus::PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === WithdrawalStatus::APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === WithdrawalStatus::REJECTED;
    }
}
