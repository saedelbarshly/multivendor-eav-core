<?php

namespace App\Observers;

use App\Models\Order;
use App\Enums\OrderStatus;
use Illuminate\Support\Str;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;

class OrderObserver
{

    public function creating(Order $order): void
    {
        $order->number = strtoupper(Str::random(12));
        
        // Only set status_times if not already set (to preserve manual timestamps)
        if (empty($order->status_times)) {
            $order->status_times = [OrderStatus::PENDING->value => now()];
        }
    }
    /**
     * Handle the Order "created" event.
     */
    public function created(Order $order): void
    {
        notifySafely($order->vendor, new GeneralNotification(NotificationMessages::vendorNewOrder($order)));
    }

    /**
     * Handle the Order "updated" event.
     */
    public function updated(Order $order): void
    {
        //
    }

    /**
     * Handle the Order "deleted" event.
     */
    public function deleted(Order $order): void
    {
        //
    }

    /**
     * Handle the Order "restored" event.
     */
    public function restored(Order $order): void
    {
        //
    }

    /**
     * Handle the Order "force deleted" event.
     */
    public function forceDeleted(Order $order): void
    {
        //
    }
}
