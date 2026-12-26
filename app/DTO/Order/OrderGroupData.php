<?php

namespace App\DTO\Order;

use App\Enums\OrderStatus;

readonly class OrderGroupData
{
    public function __construct(
        public string $number,
        public int $clientId,
        public int $locationId,
        public OrderStatus $status,
        public ?object $clientData = null,
        public ?object $locationData = null,
        public ?string $phoneCode = null,
        public ?string $phone = null,
        public ?string $deliveryMethod = null,
        public ?string $route = null,
    ) {}

    public function toArray(): array
    {
        return [
            'number'          => $this->number,
            'client_id'       => $this->clientId,
            'location_id'     => $this->locationId,
            'status'          => $this->status,
            'client_data'     => $this->clientData,
            'location_data'   => $this->locationData,
            'phone_code'      => $this->phoneCode,
            'phone'           => $this->phone,
            'delivery_method' => $this->deliveryMethod,
            'route'           => $this->route,
        ];
    }

    public static function create(
        string $number,
        int $clientId,
        int $locationId,
        ?object $client = null,
        ?object $location = null,
        ?string $phoneCode = null,
        ?string $phone = null,
        ?string $deliveryMethod = null,
        ?string $route = null,
    ): self {
        return new self(
            number: $number,
            clientId: $clientId,
            locationId: $locationId,
            status: OrderStatus::PENDING,
            clientData: $client,
            locationData: $location,
            phoneCode: $phoneCode,
            phone: $phone,
            deliveryMethod: $deliveryMethod,
            route: $route
        );
    }
}
