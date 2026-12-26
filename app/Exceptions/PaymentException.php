<?php

namespace App\Exceptions;

use Exception;

class PaymentException extends Exception
{
    /**
     * Create a new payment exception for insufficient balance
     */
    public static function insufficientBalance(float $required, float $available): self
    {
        return new self("Insufficient balance. Required: {$required}, Available: {$available}");
    }

    /**
     * Create a new payment exception for gateway failure
     */
    public static function gatewayFailed(string $message): self
    {
        return new self("Payment gateway error: {$message}");
    }

    /**
     * Create a new payment exception for pre-check failure
     */
    public static function preCheckFailed(string $reason): self
    {
        return new self("Payment pre-check failed: {$reason}");
    }
}
