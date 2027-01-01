<?php

namespace Tests\Feature;

use App\Enums\DeliveryMethod;
use App\Enums\DriverCashType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserType;
use App\Enums\WalletTransactionType;
use App\Models\DriverCashMovement;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\General\DriverCashService;
use App\Services\General\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cash orders: when they count as paid, and the cash that drivers hold.
 */
class DriverCashTest extends TestCase
{
    use RefreshDatabase;

    private const DRIVER_ORDERS = '/api/app/driver/orders';

    private const ADMIN = '/api/dashboard/admin';

    private User $driver;

    private User $vendor;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Merchant::factory()->create()->user;
        $this->driver = $this->user(UserType::DRIVER);
        $this->admin = $this->user(UserType::ADMIN, ['is_super' => true]);
    }

    public function test_a_cash_order_is_paid_when_the_driver_closes_it(): void
    {
        $group = $this->orderGroup();
        $this->actingIn($this->driver);

        foreach (['accepted', 'processing', 'in_the_way', 'delivered'] as $status) {
            $this->move($group)->assertOk();
            $this->assertSame($status, $group->refresh()->status->value);
            $this->assertSame(PaymentStatus::NOT_PAID, $group->payment->payment_status);
        }
        $this->assertSame(0, DriverCashMovement::count());

        $this->move($group)->assertOk();

        $payment = $group->refresh()->payment;
        $this->assertSame(OrderStatus::COMPLETED, $group->status);
        $this->assertSame(PaymentStatus::PAID, $payment->payment_status);
        $this->assertEquals(115, $payment->paid_amount);

        $movement = DriverCashMovement::sole();
        $this->assertSame(DriverCashType::COLLECTED, $movement->type);
        $this->assertEquals(115, $movement->amount);
        $this->assertTrue($movement->driver->is($this->driver));
        $this->assertTrue($movement->orderGroup->is($group));

        // The delivery fee is still added to the wallet
        $this->assertEquals(15, $this->driver->wallet()->value('balance'));
        $this->assertEquals(115, $this->balance());
    }

    public function test_an_order_is_not_closed_twice(): void
    {
        $group = $this->orderGroup(OrderStatus::DELIVERED, $this->driver);
        $this->actingIn($this->driver);

        $this->move($group)->assertOk();
        $this->move($group)->assertStatus(400);

        $this->assertEquals(115, $this->balance());
        $this->assertEquals(15, $this->driver->wallet()->value('balance'));
    }

    public function test_the_cash_of_one_order_is_recorded_once(): void
    {
        $group = $this->orderGroup(OrderStatus::DELIVERED, $this->driver);
        $cash = app(DriverCashService::class);

        $cash->collect($group, $this->driver);
        $cash->collect(OrderGroup::find($group->id), $this->driver);

        $this->assertSame(1, DriverCashMovement::count());
    }

    public function test_an_order_that_was_paid_online_adds_no_cash(): void
    {
        $group = $this->orderGroup(OrderStatus::DELIVERED, $this->driver, PaymentMethod::ONLINE);
        $this->actingIn($this->driver);

        $this->move($group)->assertOk();

        $this->assertSame(0, DriverCashMovement::count());
    }

    /** The admin route cannot reach this status yet, so the model is moved directly */
    public function test_a_cash_order_that_the_company_closes_adds_no_custody(): void
    {
        $group = $this->orderGroup(OrderStatus::SHIPPED, $this->driver);

        $this->assertTrue(OrderGroup::find($group->id)->received());

        $this->assertSame(OrderStatus::RECEIVED, $group->refresh()->status);
        $this->assertSame(PaymentStatus::PAID, $group->payment->payment_status);
        $this->assertSame(0, DriverCashMovement::count());
    }

    public function test_a_pickup_order_is_paid_when_the_vendor_hands_it_over(): void
    {
        $group = $this->orderGroup(OrderStatus::PROCESSING, delivery: DeliveryMethod::RECEIVE);
        $this->actingIn($this->vendor);

        $this->patchJson("/api/dashboard/vendor/orders/{$group->orders()->value('id')}/deliver")->assertOk();

        $this->assertSame(OrderStatus::COMPLETED, $group->refresh()->status);
        $this->assertSame(PaymentStatus::PAID, $group->payment->payment_status);
        $this->assertSame(0, DriverCashMovement::count());

        // The vendor took 115 from the client and earned 100 of it
        $this->assertEquals(-15, $this->vendor->wallet()->value('balance'));
        $this->assertSame(WalletTransactionType::CASH_SETTLEMENT, WalletTransaction::sole()->type);
        $this->assertEquals(15, WalletTransaction::sole()->amount);
    }

    public function test_the_platform_pays_the_coupon_of_a_pickup_order(): void
    {
        $group = $this->orderGroup(OrderStatus::PROCESSING, delivery: DeliveryMethod::RECEIVE);
        $group->orders()->update(['total' => 80]);

        $this->assertTrue($group->orders()->sole()->deliver());

        $this->assertEquals(20, $this->vendor->wallet()->value('balance'));
    }

    public function test_a_pickup_order_that_was_paid_online_pays_the_vendor(): void
    {
        $group = $this->orderGroup(OrderStatus::PROCESSING, null, PaymentMethod::ONLINE, DeliveryMethod::RECEIVE);

        $this->assertTrue($group->orders()->sole()->deliver());

        $this->assertEquals(100, $this->vendor->wallet()->value('balance'));
    }

    public function test_a_driver_at_the_limit_gets_no_new_cash_order(): void
    {
        Setting::create(['key' => 'max_debt', 'value' => 200]);
        $this->hold(199.99);
        $this->actingIn($this->driver);

        // The new order may go above the limit
        $first = $this->orderGroup();
        $this->move($first)->assertOk();

        $this->hold(0.01);
        $second = $this->orderGroup();
        $this->move($second)
            ->assertStatus(400)
            ->assertJsonPath('message', 'Hand over the cash you hold before you accept a new cash order.');
        $this->assertNull($second->refresh()->driver_id);

        $this->move($this->orderGroup(method: PaymentMethod::ONLINE))->assertOk();
        $this->move($first)->assertOk();
    }

    public function test_a_driver_cannot_move_the_order_of_another_driver(): void
    {
        $group = $this->orderGroup(OrderStatus::DELIVERED, $this->user(UserType::DRIVER));
        $this->actingIn($this->driver);

        $this->move($group)->assertNotFound();

        $this->assertSame(OrderStatus::DELIVERED, $group->refresh()->status);
        $this->assertSame(0, DriverCashMovement::count());
    }

    public function test_a_driver_cannot_cancel_the_order_of_another_driver(): void
    {
        $group = $this->orderGroup(OrderStatus::PENDING, $this->user(UserType::DRIVER));
        $order = $group->orders()->sole();
        $this->actingIn($this->driver);

        $this->patchJson(self::DRIVER_ORDERS . "/{$order->id}/cancel")->assertNotFound();

        $this->assertSame(OrderStatus::PENDING, $order->refresh()->status);
    }

    public function test_an_admin_records_a_partial_handover(): void
    {
        $this->hold(195);
        $this->actingIn($this->admin);

        $this->handOver(150, 'First part')
            ->assertCreated()
            ->assertJsonPath('data.balance', 45);

        $movement = DriverCashMovement::where('type', DriverCashType::HANDED_OVER)->sole();
        $this->assertEquals(150, $movement->amount);
        $this->assertSame('First part', $movement->note);
        $this->assertTrue($movement->recordedBy->is($this->admin));
        $this->assertEquals(45, $this->balance());
    }

    #[DataProvider('refusedAmounts')]
    public function test_a_handover_above_the_balance_or_below_a_halala_is_refused(mixed $amount): void
    {
        $this->hold(100);
        $this->actingIn($this->admin);

        $this->handOver($amount)->assertStatus(422)->assertJsonPath('status', 'fail');

        $this->assertEquals(100, $this->balance());
    }

    public static function refusedAmounts(): array
    {
        return [[100.01], [0], [-5], [10.001], ['ten'], [null]];
    }

    public function test_an_admin_sees_who_holds_cash(): void
    {
        $this->hold(50);
        $other = $this->user(UserType::DRIVER);
        $this->hold(80, $other);
        $this->user(UserType::DRIVER);
        $this->actingIn($this->admin);

        $this->getJson(self::ADMIN . '/driver-cash')
            ->assertOk()
            ->assertJsonCount(2, 'data.drivers')
            ->assertJsonPath('data.drivers.0.driver.id', $other->id)
            ->assertJsonPath('data.drivers.0.balance', 80)
            ->assertJsonPath('data.drivers.1.balance', 50);
    }

    public function test_an_admin_sees_the_movements_of_a_driver(): void
    {
        $this->hold(50);
        $this->hold(80, $this->user(UserType::DRIVER));
        $this->actingIn($this->admin);

        $this->getJson(self::ADMIN . "/driver-cash/{$this->driver->id}")
            ->assertOk()
            ->assertJsonPath('data.balance', 50)
            ->assertJsonCount(1, 'data.movements.data')
            ->assertJsonPath('data.movements.data.0.type', 'collected');
    }

    public function test_only_a_driver_has_custody(): void
    {
        $this->actingIn($this->admin);

        $this->getJson(self::ADMIN . "/driver-cash/{$this->vendor->id}")->assertNotFound();
        $this->postJson(self::ADMIN . "/driver-cash/{$this->vendor->id}/handover", ['amount' => 1])->assertNotFound();
    }

    public function test_a_supervisor_needs_the_permission(): void
    {
        $this->hold(100);
        $this->actingIn($this->user(UserType::ADMIN));

        $this->getJson(self::ADMIN . '/driver-cash')->assertForbidden();
        $this->handOver(10)->assertForbidden();
    }

    public function test_a_driver_sees_only_their_own_cash(): void
    {
        $this->hold(50);
        $this->hold(80, $this->user(UserType::DRIVER));
        $this->actingIn($this->driver);

        $this->getJson('/api/app/driver/cash')
            ->assertOk()
            ->assertJsonPath('data.balance', 50)
            ->assertJsonPath('data.max_debt', 1000)
            ->assertJsonCount(1, 'data.movements.data');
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

    /** One order of 100, with 15 for the delivery */
    private function orderGroup(
        OrderStatus $status = OrderStatus::PENDING,
        ?User $driver = null,
        PaymentMethod $method = PaymentMethod::COD,
        DeliveryMethod $delivery = DeliveryMethod::DELIVERY,
    ): OrderGroup {
        $group = OrderGroup::create([
            'number' => fake()->unique()->numerify('ORDG-######'),
            'client_id' => $this->user(UserType::CLIENT)->id,
            'driver_id' => $driver?->id,
            'status' => $status,
            'delivery_method' => $delivery,
        ]);
        Order::create([
            'order_group_id' => $group->id,
            'vendor_id' => $this->vendor->id,
            'status' => $status === OrderStatus::PENDING ? OrderStatus::PENDING : OrderStatus::PROCESSING,
            'sub_total' => 100,
            'shipping_cost' => 15,
            'vendor_payout' => 100,
            'total' => 115,
        ]);

        $payments = app(PaymentService::class);
        $payments->start($payments->create($group, $method, ['shipping_cost' => 15]));

        return $group;
    }

    private function move(OrderGroup $group)
    {
        return $this->putJson(self::DRIVER_ORDERS . "/{$group->id}");
    }

    private function hold(float $amount, ?User $driver = null): void
    {
        DriverCashMovement::create([
            'driver_id' => ($driver ?? $this->driver)->id,
            'type' => DriverCashType::COLLECTED,
            'amount' => $amount,
        ]);
    }

    private function handOver(mixed $amount, ?string $note = null)
    {
        return $this->postJson(self::ADMIN . "/driver-cash/{$this->driver->id}/handover", ['amount' => $amount, 'note' => $note]);
    }

    private function balance(): float
    {
        return app(DriverCashService::class)->balance($this->driver);
    }
}
