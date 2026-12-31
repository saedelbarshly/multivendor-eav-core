<?php

namespace Tests\Feature;

use App\Enums\InventoryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Enums\UnitType;
use App\Enums\UserType;
use App\Http\Controllers\Api\App\Client\Order\ReturnController;
use App\Models\Location;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ReturnOrder;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\General\DriverCashService;
use App\Services\General\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A cancelled or returned order gives back what was paid for it and no more.
 * Every order group here has two orders of 115, from two vendors.
 */
class RefundTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_ORDERS = '/api/dashboard/admin/orders';

    private const CLIENT_ORDERS = '/api/app/client/orders';

    private const RETURNS = '/testing/returns';

    private User $client;

    private User $admin;

    private User $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = $this->user(UserType::CLIENT);
        $this->admin = $this->user(UserType::ADMIN, ['is_super' => true]);
        $this->vendor = Merchant::factory()->create()->user;
    }

    public function test_a_cancelled_cash_order_gives_nothing_back(): void
    {
        $group = $this->orderGroup(PaymentMethod::COD);

        $this->cancelAsVendor($group->orders()->first())->assertOk();
        $this->cancelAsAdmin($group)->assertOk();

        $this->assertSame(OrderStatus::CANCELLED, $group->refresh()->status);
        $this->assertSame(0, WalletTransaction::count());
        $this->assertSame(PaymentStatus::NOT_PAID, $group->payment->payment_status);
        $this->assertEquals(0, $group->payment->refund_amount);
    }

    public function test_the_driver_collects_only_what_is_left_of_a_cash_order(): void
    {
        $group = $this->orderGroup(PaymentMethod::COD);
        $this->cancelAsVendor($group->orders()->first())->assertOk();

        app(DriverCashService::class)->collect($group->refresh(), $this->user(UserType::DRIVER));

        $this->assertEquals(115, $group->payment->paid_amount);
    }

    #[DataProvider('paidMethods')]
    public function test_a_paid_order_is_given_back_in_parts(PaymentMethod $method): void
    {
        $this->client->wallet()->create(['balance' => 230]);
        $group = $this->orderGroup($method);
        $before = $this->balance();
        $first = $group->orders()->first();

        $this->cancelAsVendor($first)->assertOk();

        $this->assertEquals($before + 115, $this->balance());
        $this->assertEquals(115, $this->payment()->refund_amount);
        $this->assertEquals(115, $this->payment()->total);
        $this->assertTrue(WalletTransaction::where('type', 'refund')->sole()->modelable->is($first));

        $this->cancelAsAdmin($group)->assertOk();

        $this->assertEquals($before + 230, $this->balance());
        $this->assertEquals(230, $this->payment()->refund_amount);
        $this->assertSame(2, WalletTransaction::where('type', 'refund')->count());
    }

    public static function paidMethods(): array
    {
        return ['online' => [PaymentMethod::ONLINE], 'wallet' => [PaymentMethod::WALLET]];
    }

    public function test_cancelling_every_part_cancels_the_whole_order(): void
    {
        $group = $this->orderGroup(PaymentMethod::ONLINE);

        foreach ($group->orders as $order) {
            $this->assertTrue($order->cancel('Out of stock'));
        }

        $this->assertSame(OrderStatus::CANCELLED, $group->refresh()->status);
        $this->assertEquals(230, $this->balance());
        $this->assertEquals(230, $this->payment()->refund_amount);
    }

    public function test_an_order_cancelled_at_once_is_given_back_once(): void
    {
        $group = $this->orderGroup(PaymentMethod::ONLINE);

        $this->cancelAsAdmin($group)->assertOk();
        $this->cancelAsAdmin($group)->assertStatus(400);

        $this->assertEquals(230, $this->balance());
        $this->assertEquals(230, $this->payment()->refund_amount);
        $this->assertSame([OrderStatus::CANCELLED], $group->orders()->pluck('status')->unique()->all());
    }

    public function test_two_requests_to_cancel_one_order_give_it_back_once(): void
    {
        $order = $this->orderGroup(PaymentMethod::ONLINE)->orders()->first();
        [$first, $second] = [Order::find($order->id), Order::find($order->id)];

        $this->assertTrue($first->cancel('Changed my mind'));
        $this->assertFalse($second->cancel('Changed my mind'));

        $this->assertEquals(115, $this->balance());
    }

    public function test_a_client_cancels_their_order(): void
    {
        $order = $this->orderGroup(PaymentMethod::ONLINE)->orders()->first();
        $this->actingIn($this->client);

        $this->patchJson(self::CLIENT_ORDERS . "/{$order->id}/cancel")->assertOk();

        $this->assertSame(OrderStatus::CANCELLED, $order->refresh()->status);
        $this->assertEquals(115, $this->balance());
    }

    public function test_a_client_cannot_cancel_the_order_of_another_client(): void
    {
        $order = $this->orderGroup(PaymentMethod::ONLINE)->orders()->first();
        $this->actingIn($this->user(UserType::CLIENT));

        $this->patchJson(self::CLIENT_ORDERS . "/{$order->id}/cancel")->assertNotFound();

        $this->assertSame(OrderStatus::PENDING, $order->refresh()->status);
        $this->assertSame(0, WalletTransaction::count());
    }

    #[DataProvider('finalOrders')]
    public function test_an_order_with_a_coupon_or_deferred_payment_is_final_for_the_client(string $reason): void
    {
        $group = $this->orderGroup(PaymentMethod::ONLINE, OrderStatus::COMPLETED);
        $this->{$reason}($group);
        $this->actingIn($this->client);

        $this->patchJson(self::CLIENT_ORDERS . "/{$group->orders()->value('id')}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('message', 'This order cannot be cancelled because a coupon or deferred payment was used');
        $this->askForReturn($this->item($group))
            ->assertStatus(422)
            ->assertJsonPath('message', 'This order cannot be returned because a coupon or deferred payment was used');
    }

    public static function finalOrders(): array
    {
        return [['useCoupon'], ['deferPayment']];
    }

    public function test_a_returned_item_is_given_back(): void
    {
        $group = $this->orderGroup(PaymentMethod::ONLINE, OrderStatus::COMPLETED);
        $this->vendor->wallet()->create(['balance' => 100]);
        $return = $this->returnOf($this->item($group), 1);

        $this->assertTrue($return->delivered(InventoryType::RETURN->value));

        // 50 for the unit and 7.5 vat. The vendor gives back 50 without the 5 of commission.
        $this->assertEquals(57.5, $this->balance());
        $this->assertEquals(57.5, $this->payment()->refund_amount);
        $this->assertEquals(55, $this->vendor->wallet()->value('balance'));
        $this->assertTrue(WalletTransaction::where('type', 'refund')->sole()->modelable->is($return));
    }

    public function test_a_return_is_delivered_once(): void
    {
        $this->vendor->wallet()->create(['balance' => 500]);
        $return = $this->returnOf($this->item($this->orderGroup(PaymentMethod::ONLINE, OrderStatus::COMPLETED)), 1);
        $copy = ReturnOrder::find($return->id);

        $this->assertTrue($return->delivered(InventoryType::RETURN->value));
        $this->assertFalse($copy->delivered(InventoryType::RETURN->value));

        // An admin can approve it again, which starts the cycle from the beginning
        $return->updateStatus(ReturnStatus::PICKED);
        $this->assertFalse(ReturnOrder::find($return->id)->delivered(InventoryType::RETURN->value));

        $this->assertEquals(57.5, $this->balance());
    }

    public function test_a_return_does_not_give_back_more_than_what_is_left(): void
    {
        $group = $this->orderGroup(PaymentMethod::ONLINE, OrderStatus::COMPLETED);
        $this->vendor->wallet()->create(['balance' => 500]);
        app(PaymentService::class)->refund($this->payment(), 200, $group);

        $this->returnOf($this->item($group), 1)->delivered(InventoryType::RETURN->value);

        $this->assertEquals(230, $this->balance());
        $this->assertEquals(230, $this->payment()->refund_amount);
    }

    public function test_a_client_asks_to_return_an_item(): void
    {
        $item = $this->item($this->orderGroup(PaymentMethod::ONLINE, OrderStatus::COMPLETED));
        $this->actingIn($this->client);

        $this->askForReturn($item, 1)->assertOk();
        $this->askForReturn($item, 1)->assertOk();

        $this->assertEquals([57.5, 57.5], ReturnOrder::all()->map->refund_amount->all());
        $this->askForReturn($item, 1)
            ->assertStatus(422)
            ->assertJsonPath('message', 'The quantity is more than what is left to return.');
    }

    public function test_a_rejected_return_can_be_asked_for_again(): void
    {
        $item = $this->item($this->orderGroup(PaymentMethod::ONLINE, OrderStatus::COMPLETED));
        $this->returnOf($item, 2)->updateStatus(ReturnStatus::REJECTED);
        $this->actingIn($this->client);

        $this->askForReturn($item)->assertOk();
    }

    #[DataProvider('wrongQuantities')]
    public function test_a_wrong_quantity_is_not_returned(int $quantity): void
    {
        $item = $this->item($this->orderGroup(PaymentMethod::ONLINE, OrderStatus::COMPLETED));
        $this->actingIn($this->client);

        $this->askForReturn($item, $quantity)->assertStatus(422);

        $this->assertSame(0, ReturnOrder::count());
    }

    public static function wrongQuantities(): array
    {
        return [[3], [0], [-1]];
    }

    public function test_a_client_cannot_return_the_item_of_another_client(): void
    {
        $item = $this->item($this->orderGroup(PaymentMethod::ONLINE, OrderStatus::COMPLETED));
        $this->actingIn($this->client = $this->user(UserType::CLIENT));

        $this->askForReturn($item)->assertStatus(422)->assertJsonPath('message', 'Order item not found');

        $this->assertSame(0, ReturnOrder::count());
    }

    private function user(UserType $type, array $attributes = []): User
    {
        return User::factory()->create($attributes + ['user_type' => $type, 'is_active' => true]);
    }

    private function actingIn(User $user): void
    {
        $this->withHeaders(['user-type' => $user->user_type->value, 'Agent-Token' => 'any-text']);
        $this->actingAs($user, 'api');
    }

    private function orderGroup(PaymentMethod $method, OrderStatus $status = OrderStatus::PENDING): OrderGroup
    {
        $group = OrderGroup::create(['number' => 'ORDG-1', 'client_id' => $this->client->id, 'status' => $status, 'delivery_method' => 'delivery']);
        foreach ([$this->vendor, Merchant::factory()->create()->user] as $vendor) {
            Order::create([
                'order_group_id' => $group->id,
                'vendor_id' => $vendor->id,
                'status' => $status,
                'sub_total' => 100,
                'vat' => 15,
                'vendor_payout' => 90,
                'commission' => 10,
                'total' => 115,
            ]);
        }

        $payments = app(PaymentService::class);
        $payments->start($payments->create($group, $method, ['subtotal' => 200, 'vat_amount' => 30]));

        return $group;
    }

    /** Two units of 50 in the first order of the group */
    private function item(OrderGroup $group): OrderItem
    {
        $product = Product::create([
            'user_id' => $this->vendor->id,
            'product_type' => ProductType::SIMPLE,
            'unit_type' => UnitType::PIECE,
            'is_returnable' => true,
            'en' => ['name' => 'Rice', 'description' => 'Rice'],
        ]);
        $product->inventories()->create(['batch_number' => 'B-1', 'initial_quantity' => 5]);

        return OrderItem::create([
            'order_id' => $group->orders()->value('id'),
            'product_id' => $product->id,
            'quantity' => 2,
            'actual_price' => 50,
            'unit_price' => 50,
            'vat' => 7.5,
            'commission' => 5,
            'total' => 100,
        ]);
    }

    /** A return that was picked up from the client */
    private function returnOf(OrderItem $item, int $quantity): ReturnOrder
    {
        $return = ReturnOrder::create([
            'number' => fake()->unique()->numerify('RET-######'),
            'order_id' => $item->order_id,
            'client_id' => $this->client->id,
            'vendor_id' => $this->vendor->id,
            'type' => ReturnType::RETURN,
            'status' => ReturnStatus::PICKED,
        ]);
        $return->items()->create([
            'order_item_id' => $item->id,
            'product_id' => $item->product_id,
            'quantity' => $quantity,
            'unit_price' => 50,
            'total_price' => 50 * $quantity,
            'vat' => 7.5 * $quantity,
            'commission' => 5 * $quantity,
        ]);

        return $return;
    }

    /** The app has no route for returns yet, so the test adds one */
    private function askForReturn(OrderItem $item, ?int $quantity = null)
    {
        Route::post(self::RETURNS, [ReturnController::class, 'store'])->middleware('auth:api');
        $location = Location::create(['user_id' => $this->client->id, 'lat' => 24.7, 'lng' => 46.7]);

        return $this->postJson(self::RETURNS, array_filter([
            'location_id' => $location->id,
            'type' => 'return',
            'order_item_id' => $item->id,
            'reason' => 'Broken',
            'quantity' => $quantity,
        ], fn ($value) => $value !== null));
    }

    private function useCoupon(OrderGroup $group): void
    {
        DB::table('coupons')->insert(['id' => 1, 'code' => 'TEN', 'type' => 'percentage', 'value' => 10]);
        DB::table('coupon_users')->insert([
            'coupon_id' => 1,
            'user_id' => $this->client->id,
            'modelable_id' => $group->id,
            'modelable_type' => OrderGroup::class,
        ]);
    }

    private function deferPayment(OrderGroup $group): void
    {
        $group->payment->update(['payment_method' => PaymentMethod::DEFERRED]);
    }

    private function cancelAsVendor(Order $order)
    {
        $this->actingIn($order->vendor);

        return $this->patchJson("/api/dashboard/vendor/orders/{$order->id}/cancel", ['reason' => 'Out of stock']);
    }

    private function cancelAsAdmin(OrderGroup $group)
    {
        $this->actingIn($this->admin);

        return $this->putJson(self::ADMIN_ORDERS . "/{$group->id}", ['status' => 'cancelled', 'reason' => 'Asked by phone']);
    }

    private function payment(): Payment
    {
        return Payment::sole();
    }

    private function balance(): float
    {
        return (float) $this->client->wallet()->value('balance');
    }
}
