<?php

namespace App\Models;

use App\Casts\ModelCast;
use Illuminate\Support\Str;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filter\PaymentFilter;
use App\Traits\RelationResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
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
        'metadata'          => 'array',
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

    /**
     * What has to be paid now. A deferred order pays its shipping now and the
     * rest later.
     */
    public function amountDue(): float
    {
        return (float) ($this->metadata['online_payment_amount'] ?? $this->total);
    }
}
