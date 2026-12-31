<?php

namespace App\Models;

use App\Enums\UserType;
use App\Casts\ModelCast;
use App\Enums\OrderStatus;
use App\Filter\OrderFilter;
use App\Enums\PaymentStatus;
use App\Traits\RelationResolver;
use App\Observers\OrderObserver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\States\Order\SubOrder\Contracts\IOrderState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\States\Order\SubOrder\{PendingState, CancelledState, ProcessingState, CompletedState, FailedState, DeliveredState};

class Order extends Model
{
    use RelationResolver;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected $casts = [
        'vendor_data'   => ModelCast::class . ':' . \App\Models\User::class,
        'location_data' => ModelCast::class . ':' . \App\Models\Location::class,
        'status'        => OrderStatus::class,
        'cancel_by'     => UserType::class,
        'status_times'  => 'array',
        'sub_total'     => 'float',
        'commission'    => 'float',
        'total'         => 'float',
        'vat'           => 'float',
        'discount'      => 'float',
        'vendor_payout' => 'float',
    ];
    protected array $resolvedRelations = [
        'vendor' => 'vendor_data',
        'location' => 'location_data',
    ];


    private IOrderState $state;
    protected static function booted(): void
    {
        Order::observe(OrderObserver::class);
        static::retrieved(function (Order $order) {
            $order->setState($order->status ?? OrderStatus::PENDING);
        });
    }

    //scopes
    public function scopeFilter($query, OrderFilter $filter)
    {
        return $filter->apply($query);
    }

    public function scopeLoadRelations($query)
    {
        return $query->with(['vendor', 'items', 'location', 'orderGroup.payment', 'orderGroup.client']);
    }
    // relations
    public function orderGroup(): BelongsTo
    {
        return $this->belongsTo(OrderGroup::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function rates()
    {
        return $this->morphMany(Rate::class, 'rateable');
    }

    //Attribute
    protected function media(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->items
                ->loadMissing('product')
                ->map(fn($item) => $item->product?->main)
                ->filter()
                ->values()
                ->toArray()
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

    // state
    public function setState(OrderStatus $state): void
    {
        $this->state = match ($state) {
            OrderStatus::CANCELLED  => new CancelledState($this),
            OrderStatus::PROCESSING => new ProcessingState($this),
            OrderStatus::DELIVERED  => new DeliveredState($this),
            OrderStatus::COMPLETED  => new CompletedState($this),
            OrderStatus::FAILED     => new FailedState($this),
            default => new PendingState($this)
        };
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
        return DB::transaction(function () use ($reason) {
            $this->lockWithGroup();

            if (!$this->state->canCancel()) {
                return false;
            }
            $this->cancel_reason = $reason;
            $this->updateStatus(OrderStatus::CANCELLED);
            $this->startState(OrderStatus::CANCELLED);

            return true;
        });
    }

    /**
     * Read the order again and keep other changes to its group waiting. The
     * orders of a group share one payment, so two of them must not be
     * cancelled or delivered at the same moment.
     */
    private function lockWithGroup(): void
    {
        $this->setRelation('orderGroup', OrderGroup::query()->lockForUpdate()->findOrFail($this->order_group_id));
        $this->setRawAttributes(self::query()->lockForUpdate()->findOrFail($this->id)->getAttributes(), sync: true);
        $this->setState($this->status);
    }

    public function process(): bool
    {
        if (!$this->state->canProcessing()) {
            return false;
        }
        $this->updateStatus(OrderStatus::PROCESSING);
        $this->startState(OrderStatus::PROCESSING);
        return true;
    }

    public function deliver(): bool
    {
        // The last delivered part of a pickup order closes it and pays the vendors
        return DB::transaction(function () {
            $this->lockWithGroup();

            if (!$this->state->canDelivered()) {
                return false;
            }
            $this->updateStatus(OrderStatus::DELIVERED);
            $this->startState(OrderStatus::DELIVERED);

            return true;
        });
    }

    public function complete(): bool
    {
        if (!$this->state->canCompleted()) {
            return false;
        }
        $this->updateStatus(OrderStatus::COMPLETED);
        $this->startState(OrderStatus::COMPLETED);
        return true;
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
}
