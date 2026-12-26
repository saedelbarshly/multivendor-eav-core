<?php

namespace App\Enums;

enum ClientCreditStatus: string
{
    case PENDING = 'pending';
    case ACTIVE = 'active';
    case WAITING_PAID = 'waiting_paid';
    case PAID = 'paid';
    case OVERDUE = 'overdue';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}
