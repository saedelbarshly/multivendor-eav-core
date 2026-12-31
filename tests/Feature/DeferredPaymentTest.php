<?php

namespace Tests\Feature;

use App\Enums\ClientCreditStatus;
use App\Enums\CouponApplyOn;
use App\Enums\CouponType;
use App\Enums\DeferredInvoiceStatus;
use App\Enums\InventoryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Enums\UnitType;
use App\Enums\UserType;
use App\Models\Cart;
use App\Models\ClientCredit;
use App\Models\Coupon;
use App\Models\DeferredInvoice;
use App\Models\Location;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\General\DeferredPaymentService;
use App\Services\General\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Orders on credit. The client pays the shipping when ordering and repays the
 * rest, 115 for each vendor here, after the order is completed.
 */
class DeferredPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $vendor;

    private User $otherVendor;

    private DeferredInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        // The vendors here have no location, so the shipping is only the fixed fee of 10
        Setting::create(['key' => 'price_per_stop', 'value' => 0]);

        $this->vendor = Merchant::factory()->create()->user;
        $this->otherVendor = Merchant::factory()->create()->user;
        $this->client = $this->user(UserType::CLIENT);
        $this->invoice = DeferredInvoice::create(['user_id' => $this->client->id, 'status' => DeferredInvoiceStatus::ACCEPTED]);
    }

    public function test_a_new_credit_can_be_used_at_once(): void
    {
        $this->addCredit($this->vendor);

        $this->assertSame(ClientCreditStatus::ACTIVE, ClientCredit::sole()->status);
        $this->order([$this->vendor])->assertCreated();
    }

    public function test_only_the_shipping_is_paid_when_ordering(): void
    {
        $this->addCredit($this->vendor);
        $this->addCredit($this->otherVendor);

        $this->order([$this->vendor, $this->otherVendor])->assertCreated();

        $payment = Payment::sole();
        $this->assertSame(PaymentStatus::PARTIALLY_PAID, $payment->payment_status);
        $this->assertEquals(240, $payment->total);
        $this->assertEquals(10, $payment->paid_amount);
        $this->assertEquals($this->invoice->id, $payment->deferred_invoice_id);
        $this->assertUsed(115, $this->vendor);
        $this->assertUsed(115, $this->otherVendor);
    }

    public function test_an_order_above_the_credit_is_refused(): void
    {
        $this->addCredit($this->vendor, 114.99);

        $this->order([$this->vendor])->assertStatus(400);

        $this->assertSame(0, OrderGroup::count());
        $this->assertUsed(0, $this->vendor);
    }

    public function test_a_failed_shipping_payment_gives_the_credit_back(): void
    {
        $this->addCredit($this->vendor);
        $this->order([$this->vendor]);
        $payment = Payment::sole();
        $payment->update(['payment_status' => PaymentStatus::NOT_PAID, 'paid_amount' => 0]);

        app(PaymentService::class)->fail($payment, 'Card refused');

        $this->assertUsed(0, $this->vendor);
    }

    public function test_an_order_is_repaid_after_it_is_completed(): void
    {
        $this->addCredit($this->vendor);
        $this->order([$this->vendor]);

        $this->repay($this->vendor)
            ->assertStatus(400)
            ->assertJsonPath('message', 'You can repay an order after it is completed.');
        $this->assertSame(1, Payment::count());

        $this->complete(OrderGroup::sole());
        $this->assertNull($this->vendor->wallet()->value('balance'));

        $this->repay($this->vendor)
            ->assertOk()
            ->assertJsonPath('data.payment.payment_status', 'paid')
            ->assertJsonPath('data.credit.status', 'active');

        $credit = $this->credit($this->vendor);
        $this->assertUsed(0, $this->vendor);
        $this->assertEquals(0, $credit->vat_amount);
        $this->assertSame(PaymentStatus::PAID, OrderGroup::sole()->payment->payment_status);
        $this->assertEquals(10, OrderGroup::sole()->payment->paid_amount);
        $this->assertEquals(OrderGroup::sole()->orders()->value('vendor_payout'), $this->vendor->wallet()->value('balance'));
    }

    public function test_an_open_order_stays_on_the_credit(): void
    {
        $this->addCredit($this->vendor);
        $this->order([$this->vendor]);
        $this->complete(OrderGroup::sole());
        $this->order([$this->vendor]);
        $this->assertUsed(230, $this->vendor);

        $this->repay($this->vendor)
            ->assertOk()
            ->assertJsonPath('data.payment.paid_amount', 115)
            ->assertJsonPath('data.credit.used_credit', 115)
            ->assertJsonPath('data.credit.payable_amount', 0)
            ->assertJsonPath('data.credit.status', 'active');
        $this->repay($this->vendor)->assertStatus(400);

        $this->complete(OrderGroup::latest('id')->first());
        $this->repay($this->vendor)->assertOk()->assertJsonPath('data.credit.used_credit', 0);

        $this->assertUsed(0, $this->vendor);
        $this->assertEquals(Order::sum('vendor_payout'), $this->vendor->wallet()->value('balance'));
    }

    public function test_a_repaid_credit_is_used_again(): void
    {
        $this->addCredit($this->vendor, 115);
        $this->order([$this->vendor])->assertCreated();
        $this->complete(OrderGroup::sole());
        $this->order([$this->vendor])->assertStatus(400);

        $this->repay($this->vendor)->assertOk();

        $this->order([$this->vendor])->assertCreated();
    }

    public function test_an_overdue_credit_closes_when_it_is_repaid(): void
    {
        $this->addCredit($this->vendor);
        $this->order([$this->vendor]);
        $this->complete(OrderGroup::sole());
        $this->travel(31)->days();
        $this->artisan('inventory:check-client-credit');
        $this->assertSame(ClientCreditStatus::OVERDUE, $this->credit($this->vendor)->status);
        $this->requestCredit($this->vendor)->assertStatus(400);

        $this->repay($this->vendor)->assertOk()->assertJsonPath('data.credit.status', 'paid');

        $this->assertNotNull($this->credit($this->vendor)->paid_at);
        $this->requestCredit($this->vendor)->assertOk();
    }

    public function test_a_vendor_gives_a_new_credit_after_the_old_one_expires(): void
    {
        $this->addCredit($this->vendor);
        $this->requestCredit($this->vendor)->assertStatus(400);

        $this->travel(30)->days();
        $this->requestCredit($this->vendor)->assertStatus(400);

        $this->travel(1)->days();
        $this->artisan('inventory:check-client-credit');
        // Nothing is owed, so the client gets no reminder to pay
        $this->assertSame(ClientCreditStatus::ACTIVE, $this->credit($this->vendor)->status);
        $this->requestCredit($this->vendor)->assertOk();

        $this->assertSame(2, ClientCredit::count());
        $this->order([$this->vendor])->assertCreated();
        $this->assertEquals([0, 115], ClientCredit::orderBy('id')->pluck('used_credit')->all());
    }

    public function test_an_order_completed_during_the_payment_waits_for_the_next_one(): void
    {
        $this->addCredit($this->vendor);
        $this->order([$this->vendor]);
        $this->complete(OrderGroup::sole());
        $this->order([$this->vendor]);
        $payment = app(DeferredPaymentService::class)->createRepayment($this->credit($this->vendor), PaymentMethod::ONLINE);

        $this->complete(OrderGroup::latest('id')->first());

        $this->assertTrue(app(PaymentService::class)->start($payment)->isPaid());
        $this->assertUsed(115, $this->vendor);
    }

    public function test_the_same_order_is_not_repaid_twice(): void
    {
        $this->addCredit($this->vendor);
        $this->order([$this->vendor]);
        $this->complete(OrderGroup::sole());
        $deferred = app(DeferredPaymentService::class);
        $first = $deferred->createRepayment($this->credit($this->vendor), PaymentMethod::ONLINE);
        $second = $deferred->createRepayment($this->credit($this->vendor), PaymentMethod::ONLINE);

        $this->assertTrue(app(PaymentService::class)->start($first)->isPaid());
        $this->assertTrue(app(PaymentService::class)->start($second)->isFailed());

        $this->assertSame(1, WalletTransaction::where('user_id', $this->vendor->id)->count());
    }

    public function test_the_vendor_gets_the_same_as_in_a_normal_order(): void
    {
        $this->addCredit($this->vendor);
        $coupon = Coupon::create([
            'code' => 'TEN',
            'type' => CouponType::PERCENTAGE,
            'value' => 10,
            'limit' => 5,
            'is_active' => true,
            'apply_on' => CouponApplyOn::GENERAL,
        ]);
        $this->order([$this->vendor], ['coupon_code' => $coupon->code])->assertCreated();
        $order = Order::sole();
        $this->complete(OrderGroup::sole());

        $this->repay($this->vendor)->assertOk()->assertJsonPath('data.payment.paid_amount', 103.5);

        // 100 without the commission. The platform pays for the coupon.
        $this->assertGreaterThan(0, $order->commission);
        $this->assertEquals(100 - $order->commission, $this->vendor->wallet()->value('balance'));
    }

    public function test_cancelling_one_vendor_leaves_the_other_one(): void
    {
        $this->addCredit($this->vendor);
        $this->addCredit($this->otherVendor);
        $this->order([$this->vendor, $this->otherVendor]);

        $order = Order::where('vendor_id', $this->vendor->id)->sole();
        $this->assertTrue($order->cancel('Out of stock'));

        $this->assertUsed(0, $this->vendor);
        $this->assertEquals(0, $this->credit($this->vendor)->vat_amount);
        $this->assertUsed(115, $this->otherVendor);
        $this->assertEquals(5, $this->client->wallet()->value('balance'));
        $this->assertEquals(5, Payment::sole()->refund_amount);
    }

    public function test_an_admin_cancels_the_whole_order(): void
    {
        $this->addCredit($this->vendor);
        $this->addCredit($this->otherVendor);
        $this->order([$this->vendor, $this->otherVendor]);
        $this->actingIn($this->user(UserType::ADMIN, ['is_super' => true]));

        $this->putJson('/api/dashboard/admin/orders/' . OrderGroup::sole()->id, ['status' => 'cancelled', 'reason' => 'Asked by phone'])
            ->assertOk();

        $this->assertUsed(0, $this->vendor);
        $this->assertUsed(0, $this->otherVendor);
        $this->assertEquals(10, $this->client->wallet()->value('balance'));
    }

    public function test_each_dashboard_shows_the_deferred_part(): void
    {
        $this->addCredit($this->vendor, 1000);
        $this->addCredit($this->otherVendor, 1000);
        $this->order([$this->vendor, $this->otherVendor]);
        $group = OrderGroup::sole();

        $this->actingIn($this->user(UserType::ADMIN, ['is_super' => true]));
        $this->getJson("/api/dashboard/admin/orders/{$group->id}")
            ->assertOk()
            ->assertJsonPath('data.deferred_amount', 230)
            ->assertJsonPath('data.online_paid_amount', 10);

        $this->actingIn($this->vendor);
        $this->getJson('/api/dashboard/vendor/orders/' . $group->orders()->where('vendor_id', $this->vendor->id)->value('id'))
            ->assertOk()
            ->assertJsonPath('data.deferred_amount', 115)
            ->assertJsonPath('data.online_paid_amount', 5);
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

    private function addCredit(User $vendor, float $limit = 500): void
    {
        $this->requestCredit($vendor, $limit)->assertOk();
    }

    private function requestCredit(User $vendor, float $limit = 500)
    {
        $this->actingIn($vendor);

        return $this->postJson("/api/dashboard/vendor/deferred-invoices/{$this->invoice->id}/add-credit", ['credit_limit' => $limit]);
    }

    /** One product of 100 from each vendor, with 15% vat and 10 for the shipping */
    private function order(array $vendors, array $data = [])
    {
        $cart = Cart::firstOrCreate(['user_id' => $this->client->id]);
        $cart->items()->delete();

        foreach ($vendors as $vendor) {
            $product = Product::create([
                'user_id' => $vendor->id,
                'product_type' => ProductType::SIMPLE,
                'unit_type' => UnitType::PIECE,
                'en' => ['name' => 'Rice', 'description' => 'Rice'],
            ]);
            $product->prices()->create(['price' => 100]);
            $inventory = $product->inventories()->create(['batch_number' => 'B-1', 'initial_quantity' => 5]);
            $product->inventoryMovements()->create(['inventory_id' => $inventory->id, 'type' => InventoryType::IN, 'quantity' => 5]);
            $cart->items()->create(['vendor_id' => $vendor->id, 'product_id' => $product->id, 'quantity' => 1]);
        }

        $location = Location::create(['user_id' => $this->client->id, 'lat' => 24.7, 'lng' => 46.7]);
        $this->actingIn($this->client);

        return $this->postJson('/api/app/client/orders', $data + [
            'location_id' => $location->id,
            'delivery_method' => 'delivery',
            'payment_method' => 'deferred',
        ]);
    }

    private function complete(OrderGroup $group): void
    {
        $group->orders()->update(['status' => OrderStatus::PROCESSING]);
        $group->update(['status' => OrderStatus::DELIVERED, 'driver_id' => $this->user(UserType::DRIVER)->id]);

        $this->assertTrue(OrderGroup::find($group->id)->completed());
    }

    private function repay(User $vendor)
    {
        $this->actingIn($this->client);

        return $this->postJson(
            "/api/app/client/deferred-invoices/credits/{$this->credit($vendor)->id}/pay",
            ['payment_method' => 'online']
        );
    }

    private function credit(User $vendor): ClientCredit
    {
        return ClientCredit::where('vendor_id', $vendor->id)->sole();
    }

    private function assertUsed(float $amount, User $vendor): void
    {
        $this->assertEquals($amount, $this->credit($vendor)->used_credit);
    }
}
