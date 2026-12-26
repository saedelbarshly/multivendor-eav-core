<?php

namespace App\Enums;

enum CouponApplyOn: string
{
    case GENERAL = 'general';
    case VENDOR = 'vendor';
    case CATEGORY = 'category';
    case BRAND = 'brand';
    case FIRST_ORDER = 'first_order';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
