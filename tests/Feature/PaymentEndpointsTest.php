<?php

namespace Tests\Feature;

use App\Enums\ClientCreditStatus;
use App\Enums\CouponApplyOn;
use App\Enums\CouponType;
use App\Enums\InventoryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Enums\SubscriptionStatus;
use App\Enums\UnitType;
use App\Enums\UserType;
use App\Models\Cart;
use App\Models\ClientCredit;
use App\Models\Coupon;
use App\Models\Location;
use App\Models\Merchant;
use App\Models\OrderGroup;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The routes that take a payment: orders, subscriptions and credit repayment.
 */
class PaymentEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private const ORDERS = '/api/app/client/orders';

    private const CLIENT_SUBSCRIBE = '/api/app/client/package/subscribe';

    private const VENDOR_SUBSCRIBE = '/api/dashboard/vendor/profile/subscribe';

    private User $client;

    private User $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        // The vendors here have no location, so the shipping is only the fixed fee of 10
        Setting::create(['key' => 'price_per_stop', 'value' => 0]);

        $this->vendor = Merchant::factory()->create()->user;
        $this->client = User::factory()->create(['user_type' => UserType::CLIENT, 'is_active' => true]);
        $this->actingIn($this->client);
    }

    #[DataProvider('orderMethods')]
    public function test_an_order_is_placed(string $method, PaymentStatus $status, float $balance): void
    {
        $this->client->wallet()->create(['balance' => 500]);

        $this->postJson(self::ORDERS, $this->order($method))->assertCreated();

        // 2 x 100, 15% vat and the fixed shipping fee of 10
        $payment = Payment::sole();
        $this->assertSame($status, $payment->payment_status);
        $this->assertEquals(240, $payment->total);
        $this->assertEquals($status === PaymentStatus::PAID ? 240 : 0, $payment->paid_amount);
        $this->assertEquals(200, $payment->subtotal);
        $this->assertEquals(30, $payment->vat_amount);
        $this->assertEquals(10, $payment->shipping_cost);
        $this->assertTrue($payment->payable->is(OrderGroup::sole()));
        $this->assertSame(OrderStatus::PENDING, OrderGroup::sole()->status);
        $this->assertEquals($balance, $this->client->wallet()->value('balance'));
        $this->assertEquals(3, $this->stock());
    }

    public static function orderMethods(): array
    {
        return [
            'online' => ['online', PaymentStatus::PAID, 500],
            'cash'   => ['cod', PaymentStatus::NOT_PAID, 500],
            'wallet' => ['wallet', PaymentStatus::PAID, 260],
        ];
    }

    public function test_an_order_whose_payment_fails_gives_everything_back(): void
    {
        $wallet = $this->client->wallet()->create(['balance' => 500]);
        $coupon = $this->firstOrderCoupon();
        // The balance is spent somewhere else after the order was checked
        Payment::created(fn () => $wallet->update(['balance' => 0]));

        $this->postJson(self::ORDERS, $this->order('wallet') + ['coupon_code' => $coupon->code])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Insufficient wallet balance.');

        $this->assertSame(PaymentStatus::FAILED, Payment::sole()->payment_status);
        $this->assertSame(OrderStatus::FAILED, OrderGroup::sole()->status);
        $this->assertEquals(5, $this->stock());
        $this->assertSame(0, DB::table('coupon_users')->count());
        $this->assertTrue($coupon->refresh()->isValid($this->client));
    }

    public function test_an_order_above_the_balance_is_not_created(): void
    {
        $this->postJson(self::ORDERS, $this->order('wallet'))->assertStatus(400);

        $this->assertSame(0, OrderGroup::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_a_client_subscribes(): void
    {
        $package = $this->package();

        $this->postJson(self::CLIENT_SUBSCRIBE, ['package_id' => $package->id, 'payment_method' => 'online'])
            ->assertOk()
            ->assertJsonPath('data.is_subscribed', true);

        $subscription = Subscription::sole();
        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->status);
        $this->assertEquals(90, $subscription->amount);
        $this->assertTrue($subscription->end_at->isFuture());
        $this->assertEquals(90, Payment::sole()->paid_amount);
    }

    public function test_a_vendor_without_a_package_pays_the_monthly_fee(): void
    {
        $this->actingIn($this->vendor);

        $this->postJson(self::VENDOR_SUBSCRIBE, ['payment_method' => 'online'])
            ->assertOk()
            ->assertJsonPath('message', 'You have successfully subscribed to the package.');

        $this->assertEquals(100, Subscription::sole()->amount);
        $this->assertEquals(100, Payment::sole()->paid_amount);
    }

    public function test_an_expired_subscription_is_renewed(): void
    {
        $this->actingIn($this->vendor);
        $subscription = $this->expiredSubscription();

        $this->postJson(self::VENDOR_SUBSCRIBE, ['payment_method' => 'online'])
            ->assertOk()
            ->assertJsonPath('message', 'Your subscription has been renewed successfully.');

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->status);
        $this->assertEquals(1, $subscription->renewal_count);
        $this->assertTrue($subscription->end_at->isFuture());
    }

    public function test_a_failed_renewal_does_not_change_the_dates(): void
    {
        $this->actingIn($this->vendor);
        $wallet = $this->vendor->wallet()->create(['balance' => 500]);
        $subscription = $this->expiredSubscription();
        Payment::created(fn () => $wallet->update(['balance' => 0]));

        $this->postJson(self::VENDOR_SUBSCRIBE, ['payment_method' => 'wallet'])->assertStatus(422);

        $before = $subscription->end_at;
        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::EXPIRED, $subscription->status);
        $this->assertEquals($before->toDateTimeString(), $subscription->end_at->toDateTimeString());
        $this->assertEquals(0, $subscription->renewal_count);
        $this->assertSame(PaymentStatus::FAILED, Payment::sole()->payment_status);
    }

    #[DataProvider('subscribeRoutes')]
    public function test_an_active_subscription_is_not_paid_again(string $user, string $url): void
    {
        $this->actingIn($this->{$user});
        Subscription::factory()->create(['user_id' => $this->{$user}->id]);
        $level = DB::transactionLevel();

        $this->postJson($url, ['package_id' => $this->package()->id, 'payment_method' => 'online'])
            ->assertJsonPath('message', 'Your subscription is already active.');

        $this->assertSame(0, Payment::count());
        $this->assertSame($level, DB::transactionLevel());
    }

    public static function subscribeRoutes(): array
    {
        return [
            'client' => ['client', self::CLIENT_SUBSCRIBE],
            'vendor' => ['vendor', self::VENDOR_SUBSCRIBE],
        ];
    }

    public function test_a_client_cannot_pay_the_credit_of_another_client(): void
    {
        $credit = $this->credit();
        $this->actingIn(User::factory()->create(['user_type' => UserType::CLIENT, 'is_active' => true]));

        $this->postJson($this->payUrl($credit), ['payment_method' => 'online'])->assertForbidden();

        $this->assertSame(0, Payment::count());
    }

    private function actingIn(User $user): void
    {
        $this->withHeaders(['user-type' => $user->user_type->value, 'Agent-Token' => 'any-text']);
        $this->actingAs($user, 'api');
    }

    /** Puts two units in the cart, out of five in stock */
    private function order(string $method): array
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

        $cart = Cart::create(['user_id' => $this->client->id]);
        $cart->items()->create(['vendor_id' => $this->vendor->id, 'product_id' => $product->id, 'quantity' => 2]);

        $location = Location::create(['user_id' => $this->client->id, 'lat' => 24.7, 'lng' => 46.7]);

        return ['location_id' => $location->id, 'delivery_method' => 'delivery', 'payment_method' => $method];
    }

    private function stock(): int
    {
        return (int) Product::sole()->inventories()->sole()->available_quantity;
    }

    private function firstOrderCoupon(): Coupon
    {
        return Coupon::create([
            'code' => 'FIRST',
            'type' => CouponType::PERCENTAGE,
            'value' => 10,
            'limit' => 1,
            'is_active' => true,
            'is_first_order' => true,
            'apply_on' => CouponApplyOn::FIRST_ORDER,
        ]);
    }

    private function package(): Package
    {
        return Package::create(['price' => 90, 'duration' => 'month', 'is_active' => true]);
    }

    private function expiredSubscription(): Subscription
    {
        return Subscription::factory()->create([
            'user_id' => $this->vendor->id,
            'start_at' => now()->subDays(40),
            'end_at' => now()->subDays(10),
            'status' => SubscriptionStatus::EXPIRED,
        ]);
    }

    private function credit(): ClientCredit
    {
        return ClientCredit::create([
            'client_id' => $this->client->id,
            'vendor_id' => $this->vendor->id,
            'credit_limit' => 500,
            'used_credit' => 115,
            'vat_amount' => 15,
            'status' => ClientCreditStatus::PENDING,
        ]);
    }

    private function payUrl(ClientCredit $credit): string
    {
        return "/api/app/client/deferred-invoices/credits/{$credit->id}/pay";
    }
}
