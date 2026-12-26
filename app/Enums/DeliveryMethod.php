<?php

namespace App\Enums;

enum DeliveryMethod: string
{
    case DELIVERY = 'delivery';
    case RECEIVE = 'receive';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}
