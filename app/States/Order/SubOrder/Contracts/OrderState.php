<?php

namespace App\States\Order\SubOrder\Contracts;

use App\Enums\InventoryType;
use App\Models\Order;
use App\States\Order\SubOrder\Contracts\IOrderState;

abstract class OrderState implements IOrderState
{
    protected Order $order;

    public function __construct(Order $order)
    {
        $order->loadMissing('orderGroup');
        $this->order = $order;
    }
    protected function client()
    {
        $this->order->loadMissing('orderGroup.client');
        return $this->order->orderGroup->client;
    }
    
    protected function driver()
    {
        $this->order->loadMissing('orderGroup.driver');
        return $this->order->orderGroup->driver;
    }

    protected function vendor()
    {
        $this->order->loadMissing('vendor');
        return $this->order->vendor;
    }

    protected function payment()
    {
        $this->order->loadMissing('orderGroup.payment');
        return $this->order->orderGroup->payment;
    }

    public function handle(): Order
    {
        return $this->order;
    }

    /**
     * Put the sold units back into the batches they were taken from.
     * Units that already came back are skipped, so calling it twice is safe.
     */
    protected function returnStock(): void
    {
        $this->order->loadMissing(['items.variant', 'items.product']);

        foreach ($this->order->items as $orderItem) {
            $model = $orderItem->variant ?? $orderItem->product;
            if (!$model) {
                continue;
            }

            $batches = $model->inventoryMovements()
                ->where('order_item_id', $orderItem->id)
                ->get()
                ->groupBy('inventory_id');

            foreach ($batches as $inventoryId => $movements) {
                $quantity = $movements->where('type', InventoryType::SALE)->sum('quantity')
                    - $movements->where('type', InventoryType::RETURN)->sum('quantity');

                if ($quantity <= 0) {
                    continue;
                }

                $model->inventoryMovements()->create([
                    'inventory_id'  => $inventoryId,
                    'order_item_id' => $orderItem->id,
                    'type'          => InventoryType::RETURN,
                    'quantity'      => $quantity,
                ]);
            }
        }
    }

    public function canProcessing(): bool
    {
        return false;
    }
    public function canCancel(): bool
    {
        return false;
    }
    public function canDelivered(): bool
    {
        return false;
    }
    public function canCompleted(): bool
    {
        return false;
    }
    public function canFailed(): bool
    {
        return true;
    }
}
