<?php
namespace App\Enums;

enum OrderStatus: string
{
    case PENDING    = 'pending'; // sub and group 
    case ACCEPTED   = 'accepted'; // group - driver accepted the order
    case PROCESSING = 'processing'; // sub and group
    case SHIPPED = 'shipped'; // group
    case DELIVERED = 'delivered'; // group
    case CANCELLED = 'cancelled'; // sub and group
    case RECEIVED   = 'received'; // group
    case PREPARING  = 'preparing'; // group
    case IN_WAREHOUSE  = 'in_warehouse'; // group
    case IN_THE_WAY = 'in_the_way'; // group - driver is on the way
    case OUT_FOR_DELIVERY = 'out_for_delivery'; // group
    case COMPLETED = 'completed'; // group
    case FAILED = 'failed'; // group
    case RETURNED = 'returned'; // group
    case EXCHANGED = 'exchanged'; // group

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get statuses that are available for drivers to see and work on
     */
    public static function driverAvailableStatuses(): array
    {
        return [
            self::ACCEPTED,     // Driver accepted, needs to process
            self::PROCESSING,   // Being processed
            self::IN_THE_WAY,   // Driver is delivering
        ];
    }

    /**
     * Get statuses that represent active driver orders
     */
    public static function driverActiveStatuses(): array
    {
        return [
            self::ACCEPTED,     // Driver accepted
            self::PROCESSING,   // Being processed
            self::IN_THE_WAY,   // Driver is delivering
        ];
    }

    public function getLabel(): string
    {
        return trans('translation.enums.' . $this->value);
    }

    

}

