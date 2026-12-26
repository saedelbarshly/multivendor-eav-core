<?php
namespace App\Enums;

enum SubscriptionType: string
{
    case COMMISSION = 'commission'; 
    case MONTHLY = 'monthly';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

