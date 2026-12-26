<?php
namespace App\Enums;

enum ContactType: string
{
    case CONTACT = "contact";
    case COMPLAINT = "complaint";

    case TICKET = "ticket";
    case ORDER = "order";

    case PAYMENT = "payment";

    case RETURN = "return";

    case ACCOUNT = "account";

    case OFFER = "offer";

    case OTHER = "other";
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }

}

