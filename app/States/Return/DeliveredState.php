<?php

namespace App\States\Return;

use App\Enums\ReturnType;
use App\Enums\UserType;
use App\Enums\WalletTransactionType;
use App\Models\Product;
use App\Models\ReturnOrder;
use App\Models\Variant;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\Services\General\WalletService;
use App\States\Return\Contracts\ReturnState;

class DeliveredState extends ReturnState
{
    public function handle(): ReturnOrder
    {
        // $supervisors  = supervisors();
        $client = $this->client();
        // notifySafely($supervisors, notification: new GeneralNotification(NotificationMessages::adminReturnOrder($this->returnOrder)));
        notifySafely($client, notification: new GeneralNotification(NotificationMessages::clientReturnOrder($this->returnOrder)));

        // Handle wallet transactions for RETURN type orders
        if ($this->returnOrder->type == ReturnType::RETURN) {
            $vendorAmount = $this->returnOrder->deduction_amount;
            $clientAmount = $this->returnOrder->refund_amount;
            $clientShippingCost = 0;

            // Calculate shipping costs per item
            foreach ($this->returnOrder->items as $item) {
                if ($item->shipping_cost_by == UserType::VENDOR) {
                    $vendorAmount += $item->shipping_cost;
                }

                if ($item->shipping_cost_by == UserType::CLIENT) {
                    $clientShippingCost += $item->shipping_cost;
                }
            }

            // Vendor withdrawal
            $walletService = WalletService::make($this->vendor());
            $walletService->withdrawal(
                amount: $vendorAmount,
                type: WalletTransactionType::WITHDRAWAL,
                status: 'completed',
                reference: null,
                modelable: $this->returnOrder
            );

            // Client deposit (refund amount)
            $walletService = WalletService::make($this->client());
            $walletService->deposit(
                amount: $clientAmount,
                type: WalletTransactionType::REFUND,
                status: 'completed',
                reference: null,
                modelable: $this->returnOrder
            );

            // Client withdrawal (shipping cost)
            if ($clientShippingCost > 0) {
                $walletService->withdrawal(
                    amount: $clientShippingCost,
                    type: WalletTransactionType::WITHDRAWAL,
                    status: 'completed',
                    reference: null,
                    modelable: $this->returnOrder
                );
            }
        }

        // Handle inventory movements for all return orders
        $this->handleInventoryMovements();

        return $this->returnOrder;
    }

    /**
     * Handle inventory movements based on return type and inventory type.
     *
     * Matrix:
     *   RETURN   + RETURN  => create RETURN movement (item back to stock)
     *   RETURN   + DAMAGE  => create DAMAGE movement (item written off, already out via sale)
     *   EXCHANGE + RETURN  => create RETURN (back to stock) + SALE (replacement goes out)
     *   EXCHANGE + DAMAGE  => create DAMAGE (written off) + SALE (replacement goes out)
     */
    private function handleInventoryMovements(): void
    {
        foreach ($this->returnOrder->items as $item) {
            $model = $item->orderItem->variant ?? $item->orderItem->product;

            if (!$model || !$item->inventory_type) {
                continue;
            }

            $saleMovements = $model->inventoryMovements()
                ->where('type', \App\Enums\InventoryType::SALE)
                ->where('order_item_id', $item->order_item_id)
                ->get();

            if ($saleMovements->isEmpty()) {
                continue;
            }

            if ($this->returnOrder->type == ReturnType::RETURN) {
                foreach ($saleMovements as $saleMovement) {
                    $model->inventoryMovements()->create([
                        'inventory_id'  => $saleMovement->inventory_id,
                        'order_item_id' => $item->order_item_id,
                        'type'          => $item->inventory_type,
                        'quantity'      => $saleMovement->quantity,
                    ]);
                }

                continue;
            }

            $replacementModel = Variant::find($item->exchange_variant_id)
                ?? Product::find($item->exchange_product_id)
                ?? $model;

            $replacementQuantity = 0;

            foreach ($saleMovements as $saleMovement) {
                $model->inventoryMovements()->create([
                    'inventory_id'  => $saleMovement->inventory_id,
                    'order_item_id' => $item->order_item_id,
                    'type'          => $item->inventory_type,
                    'quantity'      => $saleMovement->quantity,
                ]);

                $replacementQuantity += $saleMovement->quantity;
            }

            $this->createReplacementSaleMovements($replacementModel, $item->order_item_id, $replacementQuantity);
        }
    }

    private function createReplacementSaleMovements($replacementModel, int $orderItemId, int $quantity): void
    {
        if ($quantity <= 0) {
            return;{}
        }

        $remainingQuantity = $quantity;
        $inventories = $replacementModel->inventories()
            ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
            ->get();

        foreach ($inventories as $inventory) {
            if ($remainingQuantity <= 0) {
                break;
            }

            $availableQuantity = $inventory->available_quantity;
            if ($availableQuantity <= 0) {
                continue;
            }

            $deductedQuantity = min($remainingQuantity, $availableQuantity);

            $replacementModel->inventoryMovements()->create([
                'inventory_id'  => $inventory->id,
                'order_item_id' => $orderItemId,
                'type'          => \App\Enums\InventoryType::SALE,
                'quantity'      => $deductedQuantity,
            ]);

            $remainingQuantity -= $deductedQuantity;
        }

        if ($remainingQuantity > 0) {
            $productName = $replacementModel->name ?? __('Replacement item');

            throw new \Exception(
                __('Insufficient inventory for exchange') . ': ' . sprintf(
                    '%s (%s: %d, %s: %d)',
                    $productName,
                    __('Required'),
                    $quantity,
                    __('Available'),
                    $quantity - $remainingQuantity
                )
            );
        }
    }
}