<?php

namespace App\Enums;

enum BillingType: string
{
    case COMMISSION = 'commission';
    case SUBSCRIPTION = 'subscription';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}
