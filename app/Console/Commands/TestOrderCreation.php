<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Models\Product;
use App\Models\Cart;
use App\Models\CartItem;
use App\Services\General\OrderService;
use App\Enums\PaymentMethod;
use DB;

class TestOrderCreation extends Command
{
    protected $signature = 'test:order-creation';
    protected $description = 'Test Order Creation Logic';

    public function handle(OrderService $orderService)
    {
        $this->info('Starting Order Creation Test...');

        try {
            DB::beginTransaction();

            // 1. Setup User and Cart
            $user = User::first(); // Assume first user
            if (!$user) {
                $this->error('No users found.');
                return;
            }
            $this->info("User: {$user->id}");

            // Ensure Cart
            $cart = Cart::firstOrCreate(['user_id' => $user->id]);

            // 2. Add Items (2 different vendors)
            $product1 = Product::where('user_id', '!=', $user->id)->first();
            $product2 = Product::where('user_id', '!=', $user->id)->where('user_id', '!=', $product1->user_id)->first(); // Different vendor

            if (!$product1 || !$product2) {
                $this->error('Not enough products/vendors to test.');
                return;
            }

            // Clean Cart First
            $cart->items()->delete();

            CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product1->id,
                'vendor_id' => $product1->user_id,
                'quantity' => 1
            ]);

            CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product2->id,
                'vendor_id' => $product2->user_id,
                'quantity' => 2
            ]);

            $this->info('Cart populated.');

            // 3. Create Order
            $data = [
                'payment_method' => PaymentMethod::COD->value,
                'location_id' => 1, // Assume location 1 exists or use a valid one
                'code' => null
            ];

            // Mock Location if needed or just assume ID 1 passes validation manually (Service doesn't validate ID existence, Request does)
            // But Service uses it in Order creation.

            $payment = $orderService->createOrder($user, $data);

            $this->info("Payment Created: {$payment->id}");
            $this->info("Total: {$payment->total}");
            $this->info("SubTotal: {$payment->subtotal}");

            // Verify Orders
            $orders = \App\Models\Order::where('payment_id', $payment->id)->get();
            $this->info("Orders Created: " . $orders->count());

            foreach ($orders as $order) {
                $this->info("Order #{$order->number} - Vendor: {$order->vendor_id} - Total: {$order->total}");
                $items = $order->items;
                $this->info("  Items: " . $items->count());
            }

            // Verify Cart Empty
            if ($cart->items()->count() == 0) {
                $this->info('Cart is empty [OK]');
            } else {
                $this->error('Cart is NOT empty [FAIL]');
            }

            DB::rollBack(); // Rollback so we don't spam DB
            $this->info('Test Completed (Rolled back successfully)');
        } catch (\Exception $e) {
            $this->error("Error: " . $e->getMessage());
            $this->error($e->getTraceAsString());
            DB::rollBack();
        }
    }
}
