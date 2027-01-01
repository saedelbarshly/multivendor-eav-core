<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Exceptions\PaymentException;
use App\Filter\SubscriptionFilter;
use App\Strategy\Payment\Payable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class Subscription extends Model implements Payable
{
    /** @use HasFactory<\Database\Factories\SubscriptionFactory> */
    use HasFactory;

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'status' => SubscriptionStatus::class,
        'amount' => 'decimal:2',
    ];

    public function scopeFilter($query, SubscriptionFilter $filter)
    {
        return $filter->apply($query);
    }

    public function scopeLoadRelations($query)
    {
        return $query->with(['user', 'package', 'payments']);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function payments()
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function scopeActive($query)
    {
        return $query->where('status', SubscriptionStatus::ACTIVE)
            ->where('end_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->status === SubscriptionStatus::ACTIVE && $this->end_at?->isFuture();
    }

    public function payableAmount(): float
    {
        return (float) $this->amount;
    }

    public function payer(): User
    {
        return $this->user;
    }

    public function onPaid(Payment $payment): void
    {
        $current = self::query()->lockForUpdate()->findOrFail($this->id);

        // Two requests at the same moment can both create a payment
        if ($current->isActive()) {
            throw new PaymentException("Subscription {$this->id} is already active.");
        }

        // Only a subscription that was paid before has a start date
        $isRenewal = $current->start_at !== null;

        $this->update([
            'status'        => SubscriptionStatus::ACTIVE,
            'start_at'      => now(),
            'end_at'        => now()->addDays(30),
            'renewal_count' => $current->renewal_count + ($isRenewal ? 1 : 0),
        ]);
    }

    public function onPaymentFailed(Payment $payment, string $reason): void
    {
        // The status and the dates change only when it is paid
    }

    protected function remainingDays(): Attribute
    {
        return Attribute::get(function () {
            if (!$this->end_at || $this->end_at->isPast()) {
                return 0;
            }

            return now()->startOfDay()
                ->diffInDays($this->end_at->startOfDay());
        });
    }
}
