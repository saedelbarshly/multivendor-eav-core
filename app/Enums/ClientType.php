<?php
namespace App\Enums;

enum ClientType: string
{
    case PREMIUM = 'premium';
    case NORMAL = 'normal';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

