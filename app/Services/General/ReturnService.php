<?php

namespace App\Services\General;

use App\Models\User;
use App\Models\Product;
use App\Models\Variant;
use App\Models\Location;
use App\Enums\ReturnMode;
use App\Enums\ReturnType;
use App\Models\OrderItem;
use App\Enums\ReturnStatus;
use App\Http\Resources\Api\App\Return\ReturnResource;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use Illuminate\Support\Facades\DB;
use App\Notifications\GeneralNotification;

class ReturnService
{
    /**
     * Main entry point - routes to appropriate handler based on type
     */
    public function create(User $user, array $data)
    {
        return match ($data['type']) {
            ReturnType::RETURN->value => $this->createReturn($user, $data),
            ReturnType::EXCHANGE->value => $this->createExchange($user, $data),
            default => json(null, trans('Invalid return type'), 'fail', 400),
        };
    }

    /**
     * Handle RETURN type - customer wants refund
     */
    private function createReturn(User $user, array $data)
    {
        DB::beginTransaction();
        try {
            // Extract order data
            $orderData = $this->extractOrderData($data);
            $orderItem = $orderData['orderItem'];
            $order = $orderData['order'];
            $location = $orderData['location'];
            $returnQuantity = $orderData['quantity'];

            // Calculate financial data for return
            $financials = $this->calculateReturnFinancials($orderItem, $returnQuantity);

            // Create return order
            $returnOrder = $this->createReturnOrder(
                user: $user,
                order: $order,
                location: $location,
                data: $data,
                prefix: 'RET'
            );

            // Create return order item with refund
            ReturnOrderItem::create([
                'return_order_id' => $returnOrder->id,
                'order_item_id'   => $orderItem->id,
                'product_id'      => $orderItem->product_id,
                'variant_id'      => $orderItem?->variant_id,
                'inventory_id'    => $orderItem?->inventory_id,
                'reason'          => $data['reason'],
                'quantity'        => $returnQuantity,
                'unit_price'      => $financials['unit_price'],
                'total_price'     => $financials['total_price'],
                'vat'             => $financials['vat'],
                'commission'      => $financials['commission'],
            ]);

            DB::commit();
            dispatch(function () use ($returnOrder) {
                notifySafely($returnOrder->vendor, new GeneralNotification(NotificationMessages::vendorReturnOrder($returnOrder)));
            })->afterResponse();
            return json(ReturnResource::make($returnOrder), trans('Return created successfully'));
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->handleError($e, 'Create return error');
        }
    }

    /**
     * Handle EXCHANGE type - customer wants replacement
     */
    private function createExchange(User $user, array $data)
    {
        DB::beginTransaction();
        try {
            // Extract order data
            $orderData = $this->extractOrderData($data);
            $orderItem = $orderData['orderItem'];
            $order = $orderData['order'];
            $location = $orderData['location'];
            $returnQuantity = $orderData['quantity'];

            // Create exchange order
            $returnOrder = $this->createReturnOrder(
                user: $user,
                order: $order,
                location: $location,
                data: $data,
                prefix: 'EXC'
            );

            // Handle exchange based on mode
            $mode = $data['mode'] ?? ReturnMode::SAME->value;

            if ($mode === ReturnMode::REPLACEMENT->value) {
                $this->createReplacementExchangeItem($returnOrder, $orderItem, $returnQuantity, $data);
            } else {
                $this->createSameExchangeItem($returnOrder, $orderItem, $returnQuantity, $data);
            }

            DB::commit();

            dispatch(function () use ($returnOrder) {
                notifySafely($returnOrder->vendor, new GeneralNotification(NotificationMessages::vendorReturnOrder($returnOrder)));
            })->afterResponse();

            return json($returnOrder, trans('Exchange created successfully'));
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->handleError($e, 'Create exchange error');
        }
    }

    /**
     * Create exchange item for SAME mode (exchange with same product)
     */
    private function createSameExchangeItem(ReturnOrder $returnOrder, OrderItem $orderItem, int $quantity, array $data): void
    {
        // Calculate original price (what customer paid)
        $originalUnitPrice = $orderItem->unit_price - $orderItem->coupon_discount;

        // Get current product/variant to check current price
        $product = $orderItem->variant_id
            ? Variant::find($orderItem->variant_id)
            : Product::find($orderItem->product_id);

        // Calculate current price (what customer would pay now)
        $currentUnitPrice = $product ? $product->price_after_discount : $originalUnitPrice;
        $totalPrice = $originalUnitPrice * $quantity;

        // Calculate price difference (positive = customer pays, negative = customer gets refund)
        $priceDifference = ($currentUnitPrice - $originalUnitPrice) * $quantity;

        ReturnOrderItem::create([
            'return_order_id'    => $returnOrder->id,
            'order_item_id'      => $orderItem->id,
            'product_id'         => $orderItem->product_id,
            'variant_id'         => $orderItem->variant_id,
            'reason'             => $data['reason'],
            'quantity'           => $quantity,
            'unit_price'         => $originalUnitPrice,
            'total_price'        => $totalPrice,
            'vat'                => 0,
            'commission'         => 0,
            'price_difference'   => round($priceDifference, 2),
            // Exchange fields remain null for SAME mode
        ]);
    }

    /**
     * Create exchange item for REPLACEMENT mode (exchange with different product)
     */
    private function createReplacementExchangeItem(ReturnOrder $returnOrder, OrderItem $orderItem, int $quantity, array $data): void
    {
        // Calculate original item financials
        $originalUnitPrice = $orderItem->unit_price - $orderItem->coupon_discount;
        $originalTotalPrice = $originalUnitPrice * $quantity;

        // Get the replacement product/variant
        $exchangeProduct = $data['exchange_variant_id']
            ? Variant::find($data['exchange_variant_id'])
            : Product::find($data['exchange_product_id']);

        if (!$exchangeProduct) {
            throw new \Exception('Exchange product not found');
        }

        // Calculate exchange product financials
        $exchangeUnitPrice = $exchangeProduct->price_after_discount;
        $exchangeTotalPrice = $exchangeUnitPrice * $quantity;

        // Calculate VAT and commission for exchange product
        $exchangeVat = $this->calculateVat($exchangeUnitPrice, $quantity);
        $exchangeCommission = $this->calculateCommission($exchangeUnitPrice, $quantity);
        $exchangeTotal = $exchangeTotalPrice + $exchangeVat;

        // Calculate price difference (positive = customer pays, negative = customer gets refund)
        $priceDifference = $exchangeTotalPrice - $originalTotalPrice;

        ReturnOrderItem::create([
            'return_order_id'       => $returnOrder->id,
            'order_item_id'         => $orderItem->id,
            'product_id'            => $orderItem->product_id,
            'variant_id'            => $orderItem->variant_id,
            'reason'                => $data['reason'],
            'quantity'              => $quantity,
            'unit_price'            => $originalUnitPrice,
            'total_price'           => $originalTotalPrice,
            'vat'                   => 0,
            'commission'            => 0,
            // Exchange product details
            'exchange_product_id'   => $data['exchange_product_id'] ?? null,
            'exchange_variant_id'   => $data['exchange_variant_id'] ?? null,
            'exchange_unit_price'   => $exchangeUnitPrice,
            'exchange_vat'          => $exchangeVat,
            'exchange_commission'   => $exchangeCommission,
            'exchange_total'        => $exchangeTotal,
            'price_difference'      => round($priceDifference, 2),
        ]);
    }

    /**
     * Extract and load order-related data
     */
    private function extractOrderData(array $data): array
    {
        $orderItem = OrderItem::with(['order.orderGroup', 'order.vendor'])
            ->findOrFail($data['order_item_id']);

        $order = $orderItem->order;
        $location = Location::find($data['location_id']);
        $quantity = $data['quantity'] ?? $orderItem->quantity;

        return [
            'orderItem' => $orderItem,
            'order'     => $order,
            'location'  => $location,
            'quantity'  => $quantity,
        ];
    }

    /**
     * Calculate financial data for return (with refund)
     */
    private function calculateReturnFinancials(OrderItem $orderItem, int $quantity): array
    {
        // All values in order_items are per unit
        $unitPriceAfterCoupon = $orderItem->unit_price - $orderItem->coupon_discount;
        $perUnitVat = $orderItem->vat;
        $perUnitCommission = $orderItem->commission;

        // Calculate totals for return quantity
        $totalPrice = $unitPriceAfterCoupon * $quantity;
        $totalVat = $perUnitVat * $quantity;
        $totalCommission = $perUnitCommission * $quantity;
        return [
            'unit_price'    => $unitPriceAfterCoupon,
            'total_price'   => $totalPrice,
            'vat'           => $totalVat,
            'commission'    => $totalCommission,
        ];
    }

    /**
     * Create return order record
     */
    private function createReturnOrder(
        User $user,
        $order,
        ?Location $location,
        array $data,
        string $prefix
    ): ReturnOrder {
        $number = $prefix . '-' . strtoupper(uniqid());

        return ReturnOrder::create([
            'number'        => $number,
            'order_id'      => $order->id,
            'client_id'     => $user->id,
            'vendor_id'     => $order->vendor_id,
            'location_id'   => $data['location_id'],
            'type'          => $data['type'],
            'status'        => ReturnStatus::PENDING, // Add this line
            'status_times'  => [
                ReturnStatus::PENDING->value => now(),
            ],
            'client_data'   => $user->toArray(),
            'vendor_data'   => $order->vendor?->toArray(),
            'location_data' => $location?->toArray(),
        ]);
    }

    /**
     * Calculate VAT for exchange product
     */
    private function calculateVat(float $unitPrice, int $quantity): float
    {
        $vatRate = setting('vat');
        return round($unitPrice * $quantity * $vatRate, 2);
    }

    /**
     * Calculate commission for exchange product
     */
    private function calculateCommission(float $unitPrice, int $quantity): float
    {
        $commissionRate = setting('commission');
        return round($unitPrice * $quantity * $commissionRate, 2);
    }

    /**
     * Handle errors consistently
     */
    private function handleError(\Throwable $e, string $message)
    {
        log_activity('error', [
            'message' => $message,
            'error'   => $e->getMessage(),
        ]);

        return json(null, trans('Operation failed'), 'fail', 400);
    }

}
