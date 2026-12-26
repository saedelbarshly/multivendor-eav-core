<?php
namespace App\Enums;

enum PaymentMethod: string
{
    case ONLINE = 'online';
    case COD = 'cod';
    case WALLET = 'wallet';
    case DEFERRED = 'deferred';
    

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }

}

