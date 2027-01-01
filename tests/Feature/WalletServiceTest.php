<?php

namespace Tests\Feature;

use App\Enums\WalletTransactionType;
use App\Models\Payment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\General\WalletService;
use App\Strategy\Payment\WalletPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Two services loaded before either one writes stand for two requests that
 * arrive at the same moment. SQLite ignores row locks, so these tests only
 * check that the balance is read again before every change.
 */
class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_the_same_balance_is_not_spent_twice(): void
    {
        $wallet = $this->wallet(balance: 100);
        [$first, $second] = $this->twoRequests();

        $first->withdrawal(80, WalletTransactionType::WITHDRAWAL);

        $this->assertRefused(fn () => $second->withdrawal(80, WalletTransactionType::WITHDRAWAL));
        $this->assertEquals(20, $wallet->refresh()->balance);
        $this->assertSame(1, $wallet->transactions()->count());
    }

    public function test_two_deposits_are_both_kept(): void
    {
        $wallet = $this->wallet(balance: 100);
        [$first, $second] = $this->twoRequests();

        $first->deposit(30, WalletTransactionType::DEPOSIT);
        $transaction = $second->deposit(20, WalletTransactionType::DEPOSIT);

        $this->assertEquals(150, $wallet->refresh()->balance);
        $this->assertEquals(130, $transaction->balance_before);
        $this->assertEquals(150, $transaction->balance_after);
    }

    public function test_an_amount_held_by_another_request_is_not_spent(): void
    {
        $wallet = $this->wallet(balance: 100);
        [$first, $second] = $this->twoRequests();

        $first->hold(80);

        $this->assertRefused(fn () => $second->withdrawal(80, WalletTransactionType::WITHDRAWAL));
        $this->assertEquals(100, $wallet->refresh()->balance);
    }

    public function test_the_same_balance_is_not_held_twice(): void
    {
        $wallet = $this->wallet(balance: 100);
        [$first, $second] = $this->twoRequests();

        $first->hold(80);

        $this->assertRefused(fn () => $second->hold(80));
        $this->assertEquals(80, $wallet->refresh()->hold_balance);
    }

    public function test_the_same_hold_is_not_released_twice(): void
    {
        $wallet = $this->wallet(balance: 100, held: 80);
        [$first, $second] = $this->twoRequests();

        $first->release(80);

        $this->assertRefused(fn () => $second->release(80));
        $this->assertEquals(0, $wallet->refresh()->hold_balance);
    }

    public function test_the_payment_check_does_not_count_the_held_amount(): void
    {
        $this->wallet(balance: 100, held: 80);

        $this->assertFalse((new WalletPayment)->start($this->payment(50))->isPaid());
        $this->assertTrue((new WalletPayment)->start($this->payment(20))->isPaid());
    }

    public function test_the_payment_check_refuses_a_user_with_no_wallet(): void
    {
        $this->assertFalse((new WalletPayment)->start($this->payment(50))->isPaid());
    }

    private function wallet(float $balance, float $held = 0): Wallet
    {
        return $this->user->wallet()->create(['balance' => $balance, 'hold_balance' => $held]);
    }

    private function twoRequests(): array
    {
        return [new WalletService($this->user), new WalletService($this->user)];
    }

    private function payment(float $total): Payment
    {
        return Payment::create(['user_id' => $this->user->id, 'total' => $total]);
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
        } catch (\Exception $e) {
            $this->assertStringContainsString('Insufficient', $e->getMessage());

            return;
        }

        $this->fail('The wallet accepted an amount it does not have.');
    }
}
