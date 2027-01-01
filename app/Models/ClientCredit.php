<?php

namespace App\Models;

use App\Enums\ClientCreditStatus;
use App\Enums\OrderStatus;
use App\Filter\ClientCreditFilter;
use App\Services\General\DeferredPaymentService;
use App\Strategy\Payment\Payable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClientCredit extends Model implements Payable
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $guarded = ['id', 'created_at', 'updated_at'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ClientCreditStatus::class,
            'credit_limit' => 'decimal:2',
            'used_credit' => 'decimal:2',
            'is_active' => 'boolean',
            'paid_at' => 'date',
            'expires_at' => 'date',
        ];
    }

    /**
     * Scope to filter active credits
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', now());
            });
    }

    /**
     * Scope to filter expired credits
     */
    public function scopeExpired($query)
    {
        return $query->where('expires_at', '<', now());
    }

    /**
     * Scope to filter pending credits
     */
    public function scopePending($query)
    {
        return $query->where('status', ClientCreditStatus::PENDING);
    }

    /**
     * Scope to filter paid credits
     */
    public function scopePaid($query)
    {
        return $query->where('status', ClientCreditStatus::PAID);
    }

    /**
     * Scope to filter overdue credits
     */
    public function scopeOverdue($query)
    {
        return $query->where('status', ClientCreditStatus::OVERDUE);
    }

    /**
     * Get the client that owns the credit
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /**
     * Get the vendor that issued the credit
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    /**
     * Get the deferred invoice
     */
    public function deferredInvoice(): BelongsTo
    {
        return $this->belongsTo(DeferredInvoice::class);
    }

    /**
     * Apply filters
     */
    public function scopeFilter($query, ClientCreditFilter $filter)
    {
        return $filter->apply($query);
    }

    /**
     * Check if credit is expired
     */
    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    /**
     * The credit can be used until the end of its last day
     */
    public function isPastExpiry(): bool
    {
        return $this->expires_at && $this->expires_at->lt(today());
    }

    /**
     * A vendor gives one credit at a time. The next one waits until this one
     * expires and nothing is owed on it.
     */
    public function scopeOpen($query)
    {
        return $query->whereNot('status', ClientCreditStatus::PAID)
            ->where(fn ($query) => $query
                ->where('used_credit', '>', 0)
                ->orWhereNull('expires_at')
                ->orWhereDate('expires_at', '>=', today()));
    }

    /**
     * Get available credit
     */
    public function getAvailableCreditAttribute(): float
    {
        return max(0, $this->credit_limit - $this->used_credit);
    }

    /**
     * Check if credit has available balance
     */
    public function hasAvailableCredit(float $amount = 0): bool
    {
        if (!$this->is_active || $this->isExpired()) {
            return false;
        }

        return $this->available_credit >= $amount;
    }

    /**
     * Deduct credit
     */
    public function deductCredit(float $amount): bool
    {
        if (!$this->hasAvailableCredit($amount)) {
            return false;
        }

        $this->used_credit += $amount;
        $this->save();

        return true;
    }

    /**
     * Add credit back (refund)
     */
    public function refundCredit(float $amount): void
    {
        $this->used_credit = max(0, $this->used_credit - $amount);
        $this->save();
    }

    /**
     * Get the orders and reversals on this credit
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    /**
     * The owed orders that are completed. The others can still be cancelled,
     * so the client does not repay them yet.
     */
    public function repayableTransactions(): HasMany
    {
        return $this->transactions()->owed()->whereExists(
            Order::query()
                ->whereColumn('order_group_id', 'credit_transactions.transactionable_id')
                ->where('vendor_id', $this->vendor_id)
                ->where('status', OrderStatus::COMPLETED)
        );
    }

    public function payableAmount(): float
    {
        return round((float) $this->repayableTransactions()->sum('amount'), 2);
    }

    public function payer(): User
    {
        return $this->client;
    }

    public function onPaid(Payment $payment): void
    {
        app(DeferredPaymentService::class)->settle($this, $payment);
    }

    public function onPaymentFailed(Payment $payment, string $reason): void
    {
        // Log the failure or handle it as needed
        \Log::error('Credit payment failed', [
            'client_credit_id' => $this->id,
            'payment_id' => $payment->id,
            'reason' => $reason,
        ]);
    }
}

