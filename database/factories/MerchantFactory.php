<?php

namespace Database\Factories;

use App\Enums\BillingType;
use App\Enums\DeliveryType;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Merchant>
 */
class MerchantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['user_type' => UserType::VENDOR, 'is_active' => true]),
            'commercial_register_number' => fake()->unique()->numerify('CR##########'),
            'iban' => fake()->numerify('SA######################'),
            'delivery_type' => DeliveryType::PLATFORM,
            'billing_type' => BillingType::COMMISSION,
            'billing_value' => 10,
            'can_change_categories' => false,
        ];
    }
}
