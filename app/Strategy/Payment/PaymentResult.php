<?php

namespace App\Strategy\Payment;

use App\Enums\PaymentOutcome;

final readonly class PaymentResult
{
    private function __construct(
        public PaymentOutcome $outcome,
        public ?string $reason = null,
        public ?string $link = null,
    ) {}

    public static function paid(): self
    {
        return new self(PaymentOutcome::PAID);
    }

    /**
     * The money comes later. Whoever receives it calls PaymentService::confirm.
     *
     * @param string|null $link The page where the user pays, if there is one
     */
    public static function waiting(?string $link = null): self
    {
        return new self(PaymentOutcome::WAITING, link: $link);
    }

    /** @param string $reason Shown to the user, so it must be translated */
    public static function failed(string $reason): self
    {
        return new self(PaymentOutcome::FAILED, reason: $reason);
    }

    public function isPaid(): bool
    {
        return $this->outcome === PaymentOutcome::PAID;
    }

    public function isWaiting(): bool
    {
        return $this->outcome === PaymentOutcome::WAITING;
    }

    public function isFailed(): bool
    {
        return $this->outcome === PaymentOutcome::FAILED;
    }
}
