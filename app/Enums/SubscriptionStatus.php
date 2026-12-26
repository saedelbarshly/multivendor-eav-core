<?php
namespace App\Enums;

enum SubscriptionStatus: string
{
    case PENDING = 'pending';

    case ACTIVE = 'active';

    case EXPIRED = 'expired';

    case FROZEN = 'frozen';

    case CANCELLED = 'cancelled';
    

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

