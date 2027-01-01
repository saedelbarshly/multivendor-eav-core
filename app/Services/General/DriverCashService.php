<?php

namespace App\Services\General;

use App\Enums\DriverCashType;
use App\Enums\PaymentMethod;
use App\Models\DriverCashMovement;
use App\Models\OrderGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The cash of orders that are paid at delivery. It is separate from the
 * driver's wallet, which holds what the driver earned.
 */
class DriverCashService
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * The client paid in cash, so the payment is confirmed now.
     *
     * @param User|null $driver Who holds the cash. Null if the company or the vendor took it.
     */
    public function collect(OrderGroup $orderGroup, ?User $driver): void
    {
        $payment = $orderGroup->payment;

        if ($payment?->payment_method !== PaymentMethod::COD) {
            return;
        }

        DB::transaction(function () use ($orderGroup, $driver, $payment) {
            if (!$this->payments->confirm($payment) || !$driver) {
                return;
            }

            DriverCashMovement::create([
                'driver_id'      => $driver->id,
                'order_group_id' => $orderGroup->id,
                'type'           => DriverCashType::COLLECTED,
                'amount'         => $payment->paid_amount,
                'recorded_by'    => $driver->id,
            ]);
        });
    }

    /**
     * The driver gave cash to the company
     *
     * @throws \DomainException If the driver holds less than this amount
     */
    public function handOver(User $driver, float $amount, User $receiver, ?string $note = null): DriverCashMovement
    {
        return DB::transaction(function () use ($driver, $amount, $receiver, $note) {
            // Two handovers at the same moment must not pass the same check
            User::query()->lockForUpdate()->findOrFail($driver->id);

            if ($amount > $this->balance($driver)) {
                throw new \DomainException(trans('The amount is more than the cash the driver holds.'));
            }

            return DriverCashMovement::create([
                'driver_id'   => $driver->id,
                'type'        => DriverCashType::HANDED_OVER,
                'amount'      => $amount,
                'recorded_by' => $receiver->id,
                'note'        => $note,
            ]);
        });
    }

    public function balance(User $driver): float
    {
        return round((float) DriverCashMovement::where('driver_id', $driver->id)->selectBalance()->value('balance'), 2);
    }

    /** A driver at the limit has to hand cash over before taking a new cash order */
    public function hasReachedLimit(User $driver): bool
    {
        return $this->balance($driver) >= $this->limit();
    }

    public function limit(): float
    {
        return (float) setting('max_debt');
    }

    /** Drivers who ever held cash, with the column "cash_balance" */
    public function drivers(): Builder
    {
        return User::query()
            ->select('users.*')
            ->whereIn('id', DriverCashMovement::select('driver_id'))
            ->addSelect(['cash_balance' => DriverCashMovement::selectBalance()->whereColumn('driver_id', 'users.id')])
            ->orderByDesc('cash_balance');
    }
}
