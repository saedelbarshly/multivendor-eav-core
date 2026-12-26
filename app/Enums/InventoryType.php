<?php
namespace App\Enums;

enum InventoryType: string
{
    case IN = 'in';
    case SALE = 'sale';
    case RETURN = 'return';
    case DAMAGE = 'damage';
    case EXPIRED = 'expired';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

