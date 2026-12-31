<?php

namespace Tests\Feature;

use App\Enums\WalletTransactionType;
use App\Events\CreditPaidEvent;
use App\Listeners\AddVendorWalletOnCreditPaid;
use App\Models\ClientCredit;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\General\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditPaidWalletTest extends TestCase
{
    use RefreshDatabase;

    private User $vendor;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Merchant::factory()->create()->user;
        $client = User::factory()->create();
        $credit = ClientCredit::create(['client_id' => $client->id, 'vendor_id' => $this->vendor->id, 'credit_limit' => 500]);
        $this->payment = Payment::create([
            'user_id' => $client->id,
            'payable_type' => ClientCredit::class,
            'payable_id' => $credit->id,
            'total' => 230,
        ]);

        foreach ([1, 2] as $number) {
            $group = OrderGroup::create(['number' => "ORDG-$number", 'client_id' => $client->id]);
            Order::create(['order_group_id' => $group->id, 'vendor_id' => $this->vendor->id, 'vendor_payout' => 50, 'total' => 115]);
            $credit->transactions()->create([
                'user_id' => $client->id,
                'transactionable_type' => OrderGroup::class,
                'transactionable_id' => $group->id,
                'amount' => 115,
                'type' => 'debit',
                'payment_id' => $this->payment->id,
            ]);
        }
    }

    public function test_the_vendor_gets_the_payout_of_the_repaid_orders(): void
    {
        $this->handle();

        $this->assertEquals(100, $this->balance());

        $transaction = WalletTransaction::sole();
        $this->assertSame(WalletTransactionType::CREDIT_PAYMENT, $transaction->type);
        $this->assertSame('completed', $transaction->status);
        $this->assertTrue($transaction->modelable->is($this->payment));
    }

    public function test_a_second_run_does_not_add_the_money_again(): void
    {
        $this->handle($this->payment->fresh());
        $this->handle($this->payment->fresh());

        $this->assertEquals(100, $this->balance());
        $this->assertSame(1, WalletTransaction::count());
    }

    public function test_a_change_made_after_the_wallet_was_loaded_is_kept(): void
    {
        $this->vendor->wallet()->create(['balance' => 50]);
        $this->payment->load('payable.vendor.wallet');
        (new WalletService($this->vendor))->withdrawal(50, WalletTransactionType::WITHDRAWAL);

        $this->handle();

        $this->assertEquals(100, $this->balance());
    }

    public function test_an_error_reaches_the_queue_so_the_job_can_run_again(): void
    {
        $fail = true;
        WalletTransaction::creating(function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('Database went away');
            }
        });

        try {
            $this->handle();
            $this->fail('The error was swallowed.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Database went away', $e->getMessage());
        }
        $this->assertEquals(0, $this->balance());

        $fail = false;
        $this->handle();

        $this->assertEquals(100, $this->balance());
        $this->assertGreaterThan(1, app(AddVendorWalletOnCreditPaid::class)->tries);
    }

    private function handle(?Payment $payment = null): void
    {
        app(AddVendorWalletOnCreditPaid::class)->handle(new CreditPaidEvent($payment ?? $this->payment));
    }

    private function balance(): float
    {
        return (float) $this->vendor->wallet()->value('balance');
    }
}
