<?php
namespace App\Enums;

enum ReturnStatus: string
{
    case PENDING    = 'pending';
    case APPROVED   = 'approved'; 
    case REJECTED   = 'rejected';
    case PICKED     = 'picked';
    case DELIVERED  = 'delivered';
    

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}

