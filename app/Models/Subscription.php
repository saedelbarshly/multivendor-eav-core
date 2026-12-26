<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Filter\SubscriptionFilter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class Subscription extends Model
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
