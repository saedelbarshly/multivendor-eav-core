<?php

namespace App\Models;

use App\Casts\ModelCast;
use Illuminate\Support\Str;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Filter\PaymentFilter;
use App\Traits\RelationResolver;
use App\Enums\SubscriptionStatus;
use App\Strategy\Payment\IPayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model implements IPayable
{
    use RelationResolver;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at', 'failure_reason'];

    protected static function booted()
    {
        static::creating(function (Payment $transaction) {
            $transaction->uuid = Str::uuid();
        });
    }
    protected $casts = [
        'user_data'         => ModelCast::class . ':' . \App\Models\User::class,
        'payment_status'    => PaymentStatus::class,
        'payment_method'    => PaymentMethod::class,
    ];


    public function scopeLoadRelations($query)
    {
        return $query->with([
            'orderGroup',
            'user'
        ]);
    }


    protected array $resolvedRelations = [
        'user' => 'user_data',
    ];

    public function scopeFilter($query, PaymentFilter $filter)
    {
        return $filter->apply($query);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function deferredInvoice(): BelongsTo
    {
        return $this->belongsTo(DeferredInvoice::class, 'deferred_invoice_id');
    }

    public function payable(): MorphTo
    {
        return $this->morphTo('payable', 'payable_type', 'payable_id', 'id');
    }

    // IPayable interface implementation
    public function getPayableAmount(): float
    {
        return (float) $this->total;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function onPaymentSuccess(): void
    {
        $this->update(['payment_status' => PaymentStatus::PAID]);
        match ($this->payable_type) {
            OrderGroup::class   => '',
            Subscription::class => $this->payable->update([
                'status'        => SubscriptionStatus::ACTIVE,
            ]),
            ClientCredit::class => $this->payable->onPaymentSuccess(),
            default => null,
        };
    }

    public function onPaymentFailure(string $reason): void
    {
        match ($this->payable_type) {
            OrderGroup::class   => event(new PaymentFailed($this)),
            Subscription::class => $this->payable->update([
                'status' => SubscriptionStatus::PENDING,
            ]),
            ClientCredit::class => $this->payable->onPaymentFailure($reason),
            default => null,
        };
    }
}
