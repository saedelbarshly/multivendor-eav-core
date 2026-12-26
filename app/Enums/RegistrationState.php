<?php
namespace App\Enums;

enum RegistrationState: string
{
    case CREDENTIALS = 'credentials';
    case DOCUMENT = 'document';
    case CODE_SENT = 'code_sent';
    case VERIFY = 'verify';
    case COMPLETE = 'complete';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
    public static function getRequiredSteps($value = null): array
    {
        return [
            self::CREDENTIALS->value,
            self::DOCUMENT->value,
            self::CODE_SENT->value,
            // self::VERIFY->value, // Not needed as a flag
            // self::COMPLETE->value, // Not needed as a flag
        ];
    }

}

