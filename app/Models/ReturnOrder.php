<?php

namespace App\Models;

use App\Casts\ModelCast;
use App\Enums\ReturnMode;
use App\Enums\ReturnType;
use App\Enums\ReturnStatus;
use App\Enums\UserType;
use App\Traits\RelationResolver;
use App\Filter\ReturnOrderFilter;
use App\States\Return\{
    ApprovedState,
    PendingState,
    RejectedState,
    PickedState,
    DeliveredState
};
use Illuminate\Database\Eloquent\Model;
use App\States\Return\Contracts\IReturnState;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnOrder extends Model
{
    use RelationResolver;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    protected $casts = [
        'client_data'   => ModelCast::class . ':' . \App\Models\User::class,
        'vendor_data'   => ModelCast::class . ':' . \App\Models\User::class,
        'location_data' => ModelCast::class . ':' . \App\Models\Location::class,
        'status'        => ReturnStatus::class,
        'status_times'  => 'array',
        'type'          => ReturnType::class,
        'mode'          => ReturnMode::class,
    ];
    protected array $resolvedRelations = [
        'client'   => 'client_data',
        'vendor'   => 'vendor_data',
        'location' => 'location_data',
    ];

    private IReturnState $state;
    protected static function booted(): void
    {
        static::retrieved(function (ReturnOrder $order) {
            $order->setState($order->status ?? ReturnStatus::PENDING);
        });
    }


    public function scopeFilter($query, ReturnOrderFilter $filter)
    {
        return $filter->apply($query);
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

    // Invoice calculations
    protected function subtotal(): Attribute
    {
        return Attribute::make(
            get: fn() => round($this->items->sum('total_price'), 2)
        );
    }

    protected function deductionAmount(): Attribute
    {
        return Attribute::make(
            get: fn() => round($this->subtotal - $this->total_commission, 2)
        );
    }

    protected function totalVat(): Attribute
    {
        return Attribute::make(
            get: fn() => round($this->items->sum('vat'), 2)
        );
    }

    protected function totalCommission(): Attribute
    {
        return Attribute::make(
            get: fn() => round($this->items->sum('commission'), 2)
        );
    }

    protected function totalShipping(): Attribute
    {
        return Attribute::make(
            get: fn() => round($this->items->sum('shipping_cost'), 2)
        );
    }

    protected function refundAmount(): Attribute
    {
        return Attribute::make(
            get: function () {
                return round($this->subtotal + $this->total_vat, 2);
            }
        );
    }

    protected function priceDifference(): Attribute
    {
        return Attribute::make(
            get: fn() => round($this->items->sum('price_difference'), 2)
        );
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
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
        return $this->hasMany(ReturnOrderItem::class);
    }

    protected function media(): Attribute
    {
        return Attribute::make(
            get: fn() => $this->items
                ->loadMissing('product')
                ->map(fn($item) => $item->product?->main)
                ->filter()
                ->values()
        );
    }


    public function setState(ReturnStatus $state): void
    {
        $this->state = match ($state) {
            ReturnStatus::APPROVED  => new ApprovedState($this),
            ReturnStatus::REJECTED  => new RejectedState($this),
            ReturnStatus::PICKED    => new PickedState($this),
            ReturnStatus::DELIVERED => new DeliveredState($this),
            default => new PendingState($this)
        };
    }


    public function updateStatus(ReturnStatus $newStatus): void
    {
        $this->status = $newStatus;
        $times = $this->status_times ?? [];
        $times[$newStatus->value] = now();
        $this->status_times = $times;
        $this->save();
    }

    public function startState(ReturnStatus $newStatus): void
    {
        $this->setState($newStatus);
        $this->state->handle();
    }

    public function approved($note, $shippingCostBy = null)
    {
        // For EXCHANGE orders, validate inventory availability before approving
        if ($this->type == ReturnType::EXCHANGE) {
            $insufficientItems = [];
            
            foreach ($this->items as $item) {
                // Get the model (variant or product)
                $model = $item->orderItem->variant ?? $item->orderItem->product;
                
                if (!$model) {
                    continue;
                }
                
                // Check if there's enough inventory for the exchange
                $requiredQuantity = $item->quantity;
                $availableQuantity = $model->available_quantity;
                
                if ($availableQuantity < $requiredQuantity) {
                    $productName = $model->name ?? $item->orderItem->product->name;
                    $insufficientItems[] = [
                        'product' => $productName,
                        'required' => $requiredQuantity,
                        'available' => $availableQuantity,
                    ];
                }
            }
            
            // If any items don't have sufficient inventory, throw an exception
            if (!empty($insufficientItems)) {
                $errorMessage = __('Insufficient inventory for exchange') . ': ';
                $details = [];
                foreach ($insufficientItems as $item) {
                    $details[] = sprintf(
                        '%s (%s: %d, %s: %d)',
                        $item['product'],
                        __('Required'),
                        $item['required'],
                        __('Available'),
                        $item['available']
                    );
                }
                throw new \Exception($errorMessage . implode(', ', $details));
            }
        }
        
        $this->update([
            'status'      => ReturnStatus::APPROVED,
            'vendor_note' => $note,
        ]);
        $this->items()->update([
            'shipping_cost_by' => UserType::CLIENT,
            'shipping_cost'    => Setting('shipping_cost')
        ]);
        $this->updateStatus(ReturnStatus::APPROVED);
        $this->startState(ReturnStatus::APPROVED);
        return true;
    }

    public function rejected($note)
    {
        $this->update([
            'status'      => ReturnStatus::REJECTED,
            'vendor_note' => $note,
        ]);
        $this->updateStatus(ReturnStatus::REJECTED);
        $this->startState(ReturnStatus::REJECTED);
        return true;
    }


    public function picked()
    {
        $this->update([
            'status' => ReturnStatus::PICKED,
        ]);
        $this->updateStatus(ReturnStatus::PICKED);
        $this->startState(ReturnStatus::PICKED);
        return true;
    }

    /**
     * The money moves here, so it happens once, even if an admin approves the
     * same return again.
     */
    public function delivered($inventoryType)
    {
        $current = self::query()->lockForUpdate()->findOrFail($this->id);

        if ($current->status !== ReturnStatus::PICKED || isset($current->status_times[ReturnStatus::DELIVERED->value])) {
            return false;
        }

        $this->update([
            'status' => ReturnStatus::DELIVERED,
        ]);

        $this->items()->update([
            'inventory_type' => $inventoryType,
        ]);
        $this->updateStatus(ReturnStatus::DELIVERED);
        $this->startState(ReturnStatus::DELIVERED);
        return true;
    }
}
