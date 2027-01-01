<?php

namespace App\Enums;

/** What a payment method answers when a payment starts */
enum PaymentOutcome
{
    case PAID;
    case WAITING;
    case FAILED;
}
