<?php
namespace App\Enums;

enum ReturnMode: string
{
    case SAME = 'same';
    case REPLACEMENT = 'replacement';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

