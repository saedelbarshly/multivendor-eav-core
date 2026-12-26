<?php
namespace App\Enums;

enum ContactStatus: string
{
    case PENDING = "pending";
    case OPEN = "open";
    case CLOSED = "closed";
    case REOPENED = "reopened";
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }

}

