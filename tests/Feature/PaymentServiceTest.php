<?php

namespace Tests\Feature;

use App\Enums\ClientCreditStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\WalletTransactionType;
use App\Exceptions\PaymentException;
use App\Models\ClientCredit;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\General\PaymentService;
use App\Strategy\Payment\Payable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $vendor;

    private PaymentService $payments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = User::factory()->create();
        $this->vendor = Merchant::factory()->create()->user;
        $this->payments = app(PaymentService::class);
    }

    #[DataProvider('payables')]
    public function test_a_new_payment_is_not_paid(string $type): void
    {
        $payable = $this->payable($type);

        $payment = $this->payments->create($payable, PaymentMethod::ONLINE, ['currency' => 'SAR'])->refresh();

        $this->assertSame(PaymentStatus::NOT_PAID, $payment->payment_status);
        $this->assertEquals(0, $payment->paid_amount);
        $this->assertEquals(115, $payment->total);
        $this->assertSame('SAR', $payment->currency);
        $this->assertTrue($payment->user->is($this->client));
        $this->assertTrue($payment->payable->is($payable));
    }

    #[DataProvider('payablesWithMethods')]
    public function test_a_payment_is_paid(string $type, PaymentMethod $method): void
    {
        $this->client->wallet()->create(['balance' => 200]);
        $payment = $this->payments->create($this->payable($type), $method);

        $result = $this->payments->start($payment);

        $this->assertTrue($result->isPaid());
        $this->assertSame(PaymentStatus::PAID, $payment->payment_status);
        $this->assertEquals(115, $payment->paid_amount);
        $this->assertEquals($method === PaymentMethod::WALLET ? 85 : 200, $this->client->wallet()->value('balance'));
    }

    public function test_a_cash_payment_waits_until_it_is_confirmed(): void
    {
        $payment = $this->payments->create($this->payable('order'), PaymentMethod::COD);

        $this->assertTrue($this->payments->start($payment)->isWaiting());
        $this->assertSame(PaymentStatus::NOT_PAID, $payment->refresh()->payment_status);
        $this->assertEquals(0, $payment->paid_amount);

        $this->assertTrue($this->payments->confirm($payment));
        $this->assertSame(PaymentStatus::PAID, $payment->payment_status);
        $this->assertEquals(115, $payment->paid_amount);
    }

    public static function payablesWithMethods(): array
    {
        return [
            'order, online'        => ['order', PaymentMethod::ONLINE],
            'order, wallet'        => ['order', PaymentMethod::WALLET],
            'subscription, online' => ['subscription', PaymentMethod::ONLINE],
            'subscription, wallet' => ['subscription', PaymentMethod::WALLET],
        ];
    }

    public static function payables(): array
    {
        return [['order'], ['subscription'], ['credit']];
    }

    #[DataProvider('payables')]
    public function test_a_failed_payment_stays_in_the_table(string $type): void
    {
        $payment = $this->payments->create($this->payable($type), PaymentMethod::WALLET);

        $result = $this->payments->start($payment);

        $this->assertTrue($result->isFailed());
        $this->assertSame('Insufficient wallet balance.', $result->reason);

        $payment = Payment::sole();
        $this->assertSame(PaymentStatus::FAILED, $payment->payment_status);
        $this->assertSame('Insufficient wallet balance.', $payment->metadata['failure_reason']);
        $this->assertEquals(0, $payment->paid_amount);
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_confirming_twice_runs_once(): void
    {
        $this->client->wallet()->create(['balance' => 500]);
        $payment = $this->payments->create($this->payable('subscription'), PaymentMethod::WALLET);
        $copy = Payment::find($payment->id);

        $this->assertTrue($this->payments->confirm($payment));
        $this->assertFalse($this->payments->confirm($copy));

        $this->assertEquals(385, $this->client->wallet()->value('balance'));
        $this->assertSame(1, WalletTransaction::count());
    }

    public function test_a_paid_payment_does_not_fail_later(): void
    {
        $payment = $this->payments->create($this->payable('order'), PaymentMethod::ONLINE);
        $copy = Payment::find($payment->id);
        $this->payments->confirm($payment);

        $this->assertFalse($this->payments->fail($copy, 'Late failure'));

        $this->assertSame(PaymentStatus::PAID, $payment->refresh()->payment_status);
        $this->assertSame(OrderStatus::PENDING, OrderGroup::sole()->status);
    }

    public function test_a_failed_payment_cannot_be_confirmed(): void
    {
        $payment = $this->payments->create($this->payable('order'), PaymentMethod::ONLINE);
        $this->payments->fail($payment, 'Card refused');

        $this->expectException(PaymentException::class);

        $this->payments->confirm($payment);
    }

    public function test_the_wallet_keeps_its_money_when_the_payable_refuses(): void
    {
        $this->client->wallet()->create(['balance' => 200]);
        $payment = $this->payments->create($this->payable('subscription'), PaymentMethod::WALLET);
        Subscription::updating(fn () => throw new \RuntimeException('Broken'));

        $result = $this->payments->start($payment);

        $this->assertTrue($result->isFailed());
        $this->assertStringNotContainsString('Broken', $result->reason);
        $this->assertEquals(200, $this->client->wallet()->value('balance'));
        $this->assertSame(PaymentStatus::FAILED, $payment->refresh()->payment_status);
    }

    public function test_money_is_not_taken_for_a_model_that_is_not_payable(): void
    {
        $this->client->wallet()->create(['balance' => 200]);
        $package = Package::create(['price' => 115, 'duration' => 'month']);
        $payment = Payment::create([
            'user_id' => $this->client->id,
            'payable_type' => Package::class,
            'payable_id' => $package->id,
            'payment_method' => PaymentMethod::WALLET,
            'total' => 115,
        ]);

        try {
            $this->payments->confirm($payment);
            $this->fail('The payment was confirmed.');
        } catch (PaymentException $e) {
            $this->assertStringContainsString(Package::class, $e->getMessage());
        }

        $this->assertEquals(200, $this->client->wallet()->value('balance'));
        $this->assertSame(PaymentStatus::NOT_PAID, $payment->refresh()->payment_status);
    }

    public function test_a_failed_order_payment_fails_the_order(): void
    {
        $payment = $this->payments->create($this->payable('order'), PaymentMethod::ONLINE);

        $this->payments->fail($payment, 'Card refused');

        $this->assertSame(OrderStatus::FAILED, OrderGroup::sole()->status);
        $this->assertSame([OrderStatus::FAILED], Order::pluck('status')->all());
    }

    public function test_a_paid_subscription_starts_on_the_day_it_is_paid(): void
    {
        $this->freezeSecond();
        $payment = $this->payments->create($this->payable('subscription'), PaymentMethod::ONLINE);
        $this->travel(2)->days();

        $this->payments->confirm($payment);

        $subscription = Subscription::sole();
        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->status);
        $this->assertEquals(now(), $subscription->start_at);
        $this->assertEquals(now()->addDays(30), $subscription->end_at);
        $this->assertEquals(0, $subscription->renewal_count);
    }

    public function test_only_the_part_that_is_due_now_is_taken(): void
    {
        $this->client->wallet()->create(['balance' => 200]);
        $payment = $this->payments->create($this->payable('order'), PaymentMethod::WALLET, [
            'metadata' => ['online_payment_amount' => 15],
        ]);

        $this->payments->start($payment);

        $this->assertEquals(15, $payment->paid_amount);
        $this->assertEquals(115, $payment->total);
        $this->assertEquals(185, $this->client->wallet()->value('balance'));
    }

    public function test_a_refund_stops_at_what_was_paid(): void
    {
        $order = $this->payable('order');
        $payment = $this->payments->create($order, PaymentMethod::ONLINE);
        $this->payments->start($payment);

        $this->assertEquals(100, $this->payments->refund($payment, 100, $order));
        $this->assertEquals(15, $this->payments->refund($payment, 100, $order));
        $this->assertEquals(0, $this->payments->refund($payment, 100, $order));

        $this->assertEquals(115, $payment->refund_amount);
        $this->assertEquals(115, $this->client->wallet()->value('balance'));
        $refunds = WalletTransaction::where('type', WalletTransactionType::REFUND)->get();
        $this->assertCount(2, $refunds);
        $this->assertTrue($refunds->first()->modelable->is($order));
    }

    public function test_an_unpaid_payment_has_nothing_to_refund(): void
    {
        $order = $this->payable('order');
        $payment = $this->payments->create($order, PaymentMethod::COD);

        $this->assertEquals(0, $this->payments->refund($payment, 115, $order));

        $this->assertSame(0, WalletTransaction::count());
    }

    private function payable(string $type): Payable&Model
    {
        return match ($type) {
            'order'        => $this->orderGroup(),
            'subscription' => Subscription::create(['user_id' => $this->client->id, 'amount' => 115]),
            'credit'       => $this->credit(),
        };
    }

    /** A credit that was used for one completed order */
    private function credit(): ClientCredit
    {
        $credit = ClientCredit::create([
            'client_id' => $this->client->id,
            'vendor_id' => $this->vendor->id,
            'credit_limit' => 500,
            'used_credit' => 115,
            'vat_amount' => 15,
            'status' => ClientCreditStatus::ACTIVE,
        ]);
        $group = $this->orderGroup();
        $group->orders()->update(['status' => OrderStatus::COMPLETED]);
        $credit->transactions()->create([
            'user_id' => $this->client->id,
            'transactionable_type' => OrderGroup::class,
            'transactionable_id' => $group->id,
            'amount' => 115,
            'type' => 'debit',
        ]);

        return $credit;
    }

    private function orderGroup(): OrderGroup
    {
        $group = OrderGroup::create(['number' => 'ORDG-1', 'client_id' => $this->client->id]);
        Order::create([
            'order_group_id' => $group->id,
            'vendor_id' => $this->vendor->id,
            'sub_total' => 100,
            'vat' => 15,
            'total' => 115,
        ]);

        return $group;
    }
}
