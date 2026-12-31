<?php

namespace Tests\Feature;

use App\Enums\DeliveryMethod;
use App\Enums\InventoryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Enums\UnitType;
use App\Enums\UserType;
use App\Models\Cart;
use App\Models\Location;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\General\PaymentService;
use App\Services\General\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A second tap on the same button must not order, pay or deliver again.
 */
class RepeatedRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        // The vendors here have no location, so the shipping is only the fixed fee of 10
        Setting::create(['key' => 'price_per_stop', 'value' => 0]);

        $this->vendor = Merchant::factory()->create()->user;
        $this->client = User::factory()->create(['user_type' => UserType::CLIENT, 'is_active' => true]);
        $this->withHeaders(['user-type' => 'client', 'Agent-Token' => 'any-text']);
        $this->actingAs($this->client, 'api');
    }

    public function test_the_same_order_is_placed_once(): void
    {
        $this->client->wallet()->create(['balance' => 1000]);
        $this->fillCart();

        $this->placeOrder()->assertCreated();
        $this->placeOrder()->assertStatus(400)->assertJsonPath('message', 'Cart is empty');

        $this->assertSame(1, OrderGroup::count());
        $this->assertSame(1, Payment::count());
        $this->assertEquals(760, $this->client->wallet()->value('balance'));
    }

    public function test_a_refused_order_keeps_the_cart(): void
    {
        $this->fillCart();

        $this->placeOrder()->assertStatus(400);

        $this->assertSame(1, $this->client->cart->items()->count());
    }

    /** Parallel orders of different clients need MySQL, because SQLite ignores row locks */
    public function test_two_lines_of_one_product_cannot_pass_the_stock(): void
    {
        $product = $this->fillCart();
        $this->client->cart->items()->create(['vendor_id' => $this->vendor->id, 'product_id' => $product->id, 'quantity' => 4]);
        $this->client->wallet()->create(['balance' => 1000]);

        $this->placeOrder()->assertStatus(400);

        $this->assertSame(0, OrderGroup::count());
    }

    public function test_a_failed_payment_puts_the_items_back_in_the_cart(): void
    {
        $this->spendBalanceDuringPayment();
        $product = $this->fillCart();

        $this->placeOrder()->assertStatus(400);

        $this->assertSame(PaymentStatus::FAILED, Payment::sole()->payment_status);
        $item = $this->client->cart->items()->sole();
        $this->assertTrue($item->product->is($product));
        $this->assertEquals(2, $item->quantity);
        $this->assertSame($this->vendor->id, $item->vendor_id);
    }

    public function test_a_failed_payment_does_not_touch_a_new_cart(): void
    {
        $this->client->wallet()->create(['balance' => 1000]);
        $this->fillCart();
        $this->placeOrder()->assertCreated();
        $newProduct = $this->fillCart();
        $payment = Payment::sole();
        $payment->update(['payment_status' => PaymentStatus::NOT_PAID]);

        app(PaymentService::class)->fail($payment, 'Card refused');

        $this->assertSame([$newProduct->id], $this->client->cart->items()->pluck('product_id')->all());
    }

    public function test_a_second_subscription_is_not_started(): void
    {
        $this->client->wallet()->create(['balance' => 1000]);

        $this->assertTrue($this->subscribe()->isPaid());
        $this->assertNull($this->subscribe());

        $this->assertSame(1, Payment::count());
        $this->assertEquals(900, $this->client->wallet()->value('balance'));
    }

    /** Both requests created their payment before either one was confirmed */
    public function test_one_subscription_is_not_paid_twice(): void
    {
        $this->client->wallet()->create(['balance' => 1000]);
        $subscription = Subscription::create(['user_id' => $this->client->id, 'amount' => 100]);
        $payments = app(PaymentService::class);
        $first = $payments->create($subscription, PaymentMethod::WALLET);
        $second = $payments->create($subscription, PaymentMethod::WALLET);

        $this->assertTrue($payments->start($first)->isPaid());
        $this->assertTrue($payments->start($second)->isFailed());

        $this->assertEquals(900, $this->client->wallet()->value('balance'));
        $this->assertEquals(0, $subscription->refresh()->renewal_count);
    }

    public function test_the_request_that_lost_hears_that_the_subscription_is_active(): void
    {
        $this->client->wallet()->create(['balance' => 1000]);
        // Another request finishes between this payment and its confirmation
        $isFirst = true;
        Payment::created(function (Payment $payment) use (&$isFirst) {
            if (!$isFirst) {
                return;
            }
            $isFirst = false;
            $payments = app(PaymentService::class);
            $payments->start($payments->create($payment->payable, PaymentMethod::WALLET));
        });

        $this->assertNull($this->subscribe());

        $this->assertEquals(900, $this->client->wallet()->value('balance'));
    }

    public function test_a_pickup_order_is_delivered_once(): void
    {
        $order = $this->pickupOrder();
        [$first, $second] = [Order::find($order->id), Order::find($order->id)];

        $this->assertTrue($first->deliver());
        $this->assertFalse($second->deliver());

        $this->assertSame(OrderStatus::COMPLETED, $order->orderGroup->refresh()->status);
        $this->assertEquals(90, $this->vendor->wallet()->value('balance'));
        // There is no driver, so nobody gets a delivery fee
        $this->assertSame(1, WalletTransaction::count());
    }

    private function subscribe()
    {
        return app(SubscriptionService::class)->subscribe($this->client, null, 100, PaymentMethod::WALLET);
    }

    /** Two units of 100, out of five in stock. The order is 240 with vat and shipping. */
    private function fillCart(): Product
    {
        $product = Product::create([
            'user_id' => $this->vendor->id,
            'product_type' => ProductType::SIMPLE,
            'unit_type' => UnitType::PIECE,
            'en' => ['name' => 'Rice', 'description' => 'Rice'],
        ]);
        $product->prices()->create(['price' => 100]);
        $inventory = $product->inventories()->create(['batch_number' => 'B-1', 'initial_quantity' => 5]);
        $product->inventoryMovements()->create(['inventory_id' => $inventory->id, 'type' => InventoryType::IN, 'quantity' => 5]);

        Cart::firstOrCreate(['user_id' => $this->client->id])
            ->items()->create(['vendor_id' => $this->vendor->id, 'product_id' => $product->id, 'quantity' => 2]);

        return $product;
    }

    private function placeOrder()
    {
        $location = Location::firstOrCreate(['user_id' => $this->client->id], ['lat' => 24.7, 'lng' => 46.7]);

        return $this->postJson('/api/app/client/orders', [
            'location_id' => $location->id,
            'delivery_method' => 'delivery',
            'payment_method' => 'wallet',
        ]);
    }

    private function spendBalanceDuringPayment(): void
    {
        $wallet = $this->client->wallet()->create(['balance' => 1000]);
        Payment::created(fn () => $wallet->update(['balance' => 0]));
    }

    private function pickupOrder(): Order
    {
        $group = OrderGroup::create([
            'number' => 'ORDG-1',
            'client_id' => $this->client->id,
            'status' => OrderStatus::PROCESSING,
            'delivery_method' => DeliveryMethod::RECEIVE,
        ]);
        $order = Order::create([
            'order_group_id' => $group->id,
            'vendor_id' => $this->vendor->id,
            'status' => OrderStatus::PROCESSING,
            'vendor_payout' => 90,
            'total' => 115,
        ]);
        $payments = app(PaymentService::class);
        $payments->start($payments->create($group, PaymentMethod::ONLINE));

        return $order;
    }
}
