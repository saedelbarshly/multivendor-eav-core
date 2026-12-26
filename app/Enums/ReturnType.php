<?php
namespace App\Enums;

enum ReturnType: string
{
    case RETURN = 'return';
    case EXCHANGE = 'exchange';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

