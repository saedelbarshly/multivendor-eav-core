<?php
namespace App\Enums;

enum UnitType: string
{
    case KG = 'kg';
    case METER = 'meter';
    case PIECE = 'piece';
    case PACKET = 'packet';
    case TON = 'ton'; 

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

