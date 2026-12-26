<?php
namespace App\Enums;

enum ProductType: string
{
    case SIMPLE = 'simple';
    case VARIANT = 'variant';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

