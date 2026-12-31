<?php

namespace App\Services\General;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use App\Enums\WalletTransactionType;
use Illuminate\Database\Eloquent\Model;

class WalletService
{
    protected User $user;
    protected Wallet $wallet;

    public function __construct(?User $user = null)
    {
        $this->user = $user ?? auth('api')->user();
        $this->wallet = $this->user->wallet()->firstOrCreate([]);
    }

    public static function make(?User $user = null): self
    {
        return new self($user);
    }

    // ---------- PUBLIC API ----------

    public function getBalance(): float
    {
        return (float) $this->wallet->balance;
    }

    public function getHoldBalance(): float
    {
        return (float) $this->wallet->hold_balance;
    }

    public function getAvailableBalance(): float
    {
        return $this->getBalance() - $this->getHoldBalance();
    }

    public function getWallet(): Wallet
    {
        return $this->wallet;
    }

    public function getTransactions($type = null)
    {
        return $this->wallet->transactions()
            ->when($type, fn($query) => $query->where('type', $type))
            ->orderByDesc('created_at')
            ->paginate(15);
    }

    public function deposit(float $amount, WalletTransactionType $type, ?string $status = 'completed', ?string $reference = null, ?Model $modelable = null, ?string $note = null)
    {
        return DB::transaction(function () use ($amount, $type, $status, $reference, $modelable, $note) {
            $this->lockWallet();

            $balanceBefore = $this->getBalance();
            $balanceAfter = $balanceBefore + $amount;

            $transaction = $this->wallet->transactions()->create([
                'user_id'        => $this->user->id,
                'modelable_type' => $modelable ? get_class($modelable) : null,
                'modelable_id'   => $modelable ? $modelable->id : null,
                'balance_before' => $balanceBefore,
                'balance_after'  => $balanceAfter,
                'amount'         => $amount,
                'type'           => $type,
                'status'         => $status,
                'reference'      => $reference,
                'note'           => $note,
            ]);

            $this->wallet->update(['balance' => $balanceAfter]);
            $this->wallet->refresh();

            return $transaction;
        });
    }

    public function withdrawal(float $amount, WalletTransactionType $type, ?string $status = 'completed', ?string $reference = null, ?Model $modelable = null, ?string $note = null)
    {
        return DB::transaction(function () use ($amount, $type, $status, $reference, $modelable, $note) {
            $this->lockWallet();

            if ($this->getAvailableBalance() < $amount) {
                throw new \Exception(__('Insufficient balance for withdrawal.'));
            }

            return $this->take($amount, $type, $status, $reference, $modelable, $note);
        });
    }

    /**
     * Take an amount that the user already owes. Unlike a withdrawal it is
     * never refused, so the balance can go below zero until the next deposit.
     */
    public function charge(float $amount, WalletTransactionType $type, ?Model $modelable = null, ?string $note = null)
    {
        return DB::transaction(function () use ($amount, $type, $modelable, $note) {
            $this->lockWallet();

            return $this->take($amount, $type, modelable: $modelable, note: $note);
        });
    }

    public function hold(float $amount)
    {
        return DB::transaction(function () use ($amount) {
            $this->lockWallet();

            if ($this->getAvailableBalance() < $amount) {
                throw new \Exception(__('Insufficient balance to hold.'));
            }

            $this->wallet->increment('hold_balance', $amount);
            $this->wallet->refresh();

            return $this->wallet;
        });
    }

    public function release(float $amount)
    {
        return DB::transaction(function () use ($amount) {
            $this->lockWallet();

            if ($this->getHoldBalance() < $amount) {
                throw new \Exception(__('Insufficient hold balance to release.'));
            }

            $this->wallet->decrement('hold_balance', $amount);
            $this->wallet->refresh();

            return $this->wallet;
        });
    }

    /** Write the transaction and lower the balance of a locked wallet */
    private function take(float $amount, WalletTransactionType $type, ?string $status = 'completed', ?string $reference = null, ?Model $modelable = null, ?string $note = null)
    {
        $balanceBefore = $this->getBalance();
        $balanceAfter = $balanceBefore - $amount;

        $transaction = $this->wallet->transactions()->create([
            'user_id'        => $this->user->id,
            'modelable_type' => $modelable ? get_class($modelable) : null,
            'modelable_id'   => $modelable ? $modelable->id : null,
            'balance_before' => $balanceBefore,
            'balance_after'  => $balanceAfter,
            'amount'         => $amount,
            'type'           => $type,
            'status'         => $status,
            'reference'      => $reference,
            'note'           => $note,
        ]);

        $this->wallet->update(['balance' => $balanceAfter]);
        $this->wallet->refresh();

        return $transaction;
    }

    /**
     * Read the wallet again and keep other requests waiting until the
     * transaction ends. Every change starts here, because the balance may have
     * changed since this service was created.
     */
    private function lockWallet(): void
    {
        $this->wallet = Wallet::query()->lockForUpdate()->findOrFail($this->wallet->id);
    }
}
