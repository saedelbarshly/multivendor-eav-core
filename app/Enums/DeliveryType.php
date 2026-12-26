<?php

namespace App\Enums;

enum DeliveryType: string
{
    case PLATFORM = 'platform';
    case MERCHANT = 'merchant';
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}
