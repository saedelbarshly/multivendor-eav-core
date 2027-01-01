<?php
namespace App\Enums;

enum WalletTransactionType: string
{
    case DEPOSIT = 'deposit';
    case WITHDRAWAL = 'withdrawal';
    case WITHDRAWAL_REQUEST = 'withdrawal_request';
    case REFUND = 'refund';
    case DISCOUNT = 'discount';
    case TAX = 'tax' ;
    case MANUAL = 'manual';
    case SCHEDULED = 'scheduled';
    case CREDIT_PAYMENT = 'credit_payment';
    case CASH_SETTLEMENT = 'cash_settlement'; // the vendor took the client's cash

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }

}

