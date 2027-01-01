<?php

namespace App\Enums;

enum DriverCashType: string
{
    case COLLECTED = 'collected'; // from a client
    case HANDED_OVER = 'handed_over'; // to the company

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }
}
