<?php

namespace App\Observers;

use App\Models\OrderItem;
use App\Enums\InventoryType;

class OrderItemObserver
{
    public function created(OrderItem $orderItem): void
    {
        $model = $orderItem->variant ?? $orderItem->product;
        if (!$model) {
            return;
        }
        $quantityToDeduct = $orderItem->quantity;

        $inventories = $model->inventories()
            ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
            ->get();

        if ($inventories->isEmpty()) {
            throw new \Exception("No inventory records found for {$orderItem->product->name}");
        }

        $lastInventoryId = $inventories->last()->id;
        $firstInventoryUsed = null;

        foreach ($inventories as $inventory) {
            if ($quantityToDeduct <= 0) {
                break;
            }

            $currentAvailable = $inventory->available_quantity;
            $isLast = $inventory->id === $lastInventoryId;

            if ($currentAvailable > 0 || $isLast) {
                $amount = $isLast ? $quantityToDeduct : min($quantityToDeduct, $currentAvailable);
                if ($amount > 0) {
                    // Store the first inventory ID used for this order item
                    if ($firstInventoryUsed === null) {
                        $firstInventoryUsed = $inventory->id;
                    }

                    $model->inventoryMovements()->create([
                        'inventory_id' => $inventory->id,
                        'order_item_id' => $orderItem->id,
                        'type'         => InventoryType::SALE,
                        'quantity'     => $amount,
                    ]);

                    $quantityToDeduct -= $amount;
                }
            }
        }

        // Update the order item with the first inventory ID used
        if ($firstInventoryUsed !== null) {
            $orderItem->update(['inventory_id' => $firstInventoryUsed]);
        }
    }

    /**
     * Handle the OrderItem "updated" event.
     */
    public function updated(OrderItem $orderItem): void
    {
        //
    }
}
