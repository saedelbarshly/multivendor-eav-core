<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Subscription>
 */
class SubscriptionFactory extends Factory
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
            'start_at' => now(),
            'end_at' => now()->addMonth(),
            'status' => SubscriptionStatus::ACTIVE,
            'amount' => 500,
        ];
    }
}
