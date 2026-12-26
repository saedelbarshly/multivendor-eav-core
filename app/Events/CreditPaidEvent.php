<?php

namespace App\Events;

use App\Models\ClientCredit;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CreditPaidEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public ClientCredit $clientCredit;

    /**
     * Create a new event instance.
     */
    public function __construct(ClientCredit $clientCredit)
    {
        $this->clientCredit = $clientCredit;
    }
}
