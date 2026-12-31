<?php

namespace App\Models;

use App\Casts\ModelCast;
use App\Enums\DeliveryMethod;
use App\Enums\OrderStatus;
use App\Enums\UserType;
use App\Filter\OrderGroupFilter;
use App\Notifications\GeneralNotification;
use App\Services\General\DeferredPaymentService;
use App\Services\General\NotificationMessages;
use App\Services\General\OrderService;
use App\States\Order\OrderGroup\{ PendingState, ShippedState, CancelledState, DeliveredState, ProcessingState, InwarehouseState, FailedState, CompletedState };
use App\States\Order\OrderGroup\AcceptedState;
use App\States\Order\OrderGroup\InTheWayState;
use App\States\Order\OrderGroup\ReceivedState;
use App\States\Order\OrderGroup\Contracts\IOrderGroupState;
use App\Strategy\Payment\Payable;
use App\Traits\RelationResolver;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\DB;

class OrderGroup extends Model implements Payable
{
    use RelationResolver;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    protected $casts = [
        'client_data'   => ModelCast::class . ':' . \App\Models\User::class,
        'driver_data'   => ModelCast::class . ':' . \App\Models\User::class,
        'location_data' => ModelCast::class . ':' . \App\Models\Location::class,
        'status'        => OrderStatus::class,
        'cancel_by'     => UserType::class,
        'delivery_method' => DeliveryMethod::class,
        'status_times'  => 'array',
        're_order'      => 'boolean'
    ];
    protected array $resolvedRelations = [
        'client' => 'client_data',
        'location' => 'location_data',
    ];

    protected static function booted()
    {
        static::creating(function ($model) {
            $model->status_times = [OrderStatus::PENDING->value => now()];
        });

        static::created(function ($model) {
            notifySafely(supervisors(), new GeneralNotification(NotificationMessages::adminNewOrder($model)));
        });

        static::retrieved(function (OrderGroup $orderGroup) {
            $orderGroup->setState($orderGroup->status ?? OrderStatus::PENDING);
        });
    }
    //scopes
    public function scopeFilter($query, OrderGroupFilter $filter)
    {
        return $filter->apply($query);
    }

    public function scopeLoadRelations($query)
    {
        return $query->with([
            'client',
            'location',
            'orders',
            'orders.vendor',
            'orders.items',
            'payment',
            'orders.items.product',
            'orders.items.variant',
            'orders.items.offer'
        ]);
    }
    // relations
    public function payment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable');
    }

    public function payableAmount(): float
    {
        return (float) $this->orders()->whereNot('status', OrderStatus::CANCELLED)->sum('total');
    }

    public function payer(): User
    {
        return $this->client;
    }

    public function onPaid(Payment $payment): void
    {
        // The order is already waiting for the vendors
    }

    public function onPaymentFailed(Payment $payment, string $reason): void
    {
        $this->failed($reason);
        Coupon::release($this);
        app(DeferredPaymentService::class)->reverseDeferredPayment($this);
        app(OrderService::class)->returnToCart($this);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }


    public function orderItems(): HasManyThrough
    {
        return $this->hasManyThrough(
            OrderItem::class,
            Order::class,
        );
    }

        public function messages(): hasMany
    {
        return $this->hasMany(Message::class,'order_id');
    }


    //Attribute
    protected function media(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->orderItems
                ->loadMissing('product')
                ->map(fn($item) => $item->product?->main)
                ->filter()
                ->values()
        );
    }

    protected function formattedStatusTimes(): Attribute
    {
        return Attribute::make(
            get: function () {
                $times = $this->status_times ?? [];
                $formatted = [];
                $timezone = config('app.timezone');

                foreach ($times as $status => $time) {
                    $key = $status;
                    $formatted[$key] = \Illuminate\Support\Carbon::parse($time)
                        ->timezone($timezone)
                        ->translatedFormat('l j F Y, h:iA');
                }
                return $formatted;
            }
        );
    }

    protected function canCancel(): Attribute
    {
        return Attribute::make(
            get: function () {
                // Check if coupon was applied
                $hasCoupon = DB::table('coupon_users')
                    ->where('modelable_id', $this->id)
                    ->where('modelable_type', OrderGroup::class)
                    ->exists();

                // Check if payment method is DEFERRED
                $isDeferredPayment = $this->payment?->payment_method === \App\Enums\PaymentMethod::DEFERRED;

                // Cannot cancel if has coupon OR is deferred payment
                return !($hasCoupon || $isDeferredPayment);
            }
        );
    }

    private IOrderGroupState $state;

    public function setState(OrderStatus $state): void
    {
        $this->state = match ($state) {
            OrderStatus::CANCELLED      => new CancelledState($this),
            OrderStatus::ACCEPTED       => new AcceptedState($this),
            OrderStatus::PROCESSING     => new ProcessingState($this),
            OrderStatus::IN_WAREHOUSE   => new InwarehouseState($this),
            OrderStatus::IN_THE_WAY     => new InTheWayState($this),
            OrderStatus::SHIPPED        => new ShippedState($this),
            OrderStatus::DELIVERED      => new DeliveredState($this),
            OrderStatus::RECEIVED       => new ReceivedState($this),
            OrderStatus::COMPLETED      => new CompletedState($this),
            OrderStatus::FAILED         => new FailedState($this),

            default                     => new PendingState($this)
        };
    }

    public function updateStatus(OrderStatus $newStatus): void
    {
        $this->status = $newStatus;
        $times = $this->status_times ?? [];
        $times[$newStatus->value] = now();
        $this->status_times = $times;
        $this->save();
    }

    protected function startState(OrderStatus $newStatus): void
    {
        $this->setState($newStatus);
        $this->state->handle();
    }

    public function failed(?string $reason): bool
    {
        if (!$this->state->canFailed()) {
            return false;
        }
        $this->cancel_reason = $reason;
        $this->updateStatus(OrderStatus::FAILED);
        $this->startState(OrderStatus::FAILED);

        return true;
    }


    public function cancel(?string $reason): bool
    {
        if (!$this->state->canCancel()) {
            return false;
        }
        $this->cancel_reason = $reason;
        $this->updateStatus(OrderStatus::CANCELLED);
        $this->startState(OrderStatus::CANCELLED);

        return true;
    }

    public function process(): bool
    {
        if (! $this->state->canProcessing()) {
            return false;
        }
        $this->updateStatus(OrderStatus::PROCESSING);
        $this->startState(OrderStatus::PROCESSING);
        return true;
    }

    public function accept($driverId): bool
    {
        if (! $this->state->canAccept()) {
            return false;
        }
        $this->driver_id = $driverId;
        $this->save();
        $this->updateStatus(OrderStatus::ACCEPTED);
        $this->startState(OrderStatus::ACCEPTED);
        return true;
    }

    public function inWarehouse(): bool
    {
        if (! $this->state->canInWarehouse()) {
            return false;
        }
        $this->updateStatus(OrderStatus::IN_WAREHOUSE);
        $this->startState(OrderStatus::IN_WAREHOUSE);
        return true;
    }

    public function inTheWay(): bool
    {
        if (! $this->state->canInTheWay()) {
            return false;
        }
        $this->updateStatus(OrderStatus::IN_THE_WAY);
        $this->startState(OrderStatus::IN_THE_WAY);
        return true;
    }

    public function shipped(): bool
    {
        if (! $this->state->canShipped()) {
            return false;
        }
        $this->updateStatus(OrderStatus::SHIPPED);
        $this->startState(OrderStatus::SHIPPED);
        return true;
    }

    public function delivered(): bool
    {
        if (! $this->state->canDelivered()) {
            return false;
        }
        $this->updateStatus(OrderStatus::DELIVERED);
        $this->startState(OrderStatus::DELIVERED);
        return true;
    }

    public function completed(): bool
    {
        if (! $this->state->canCompleted()) {
            return false;
        }
        $this->updateStatus(OrderStatus::COMPLETED);
        $this->startState(OrderStatus::COMPLETED);
        return true;
    }

    public function received(): bool
    {
        if (! $this->state->canReceived()) {
            return false;
        }
        $this->updateStatus(OrderStatus::RECEIVED);
        $this->startState(OrderStatus::RECEIVED);
        return true;
    }
}
