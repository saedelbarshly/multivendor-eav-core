<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase, WithFaker;
    /**
     * A basic test example.
     */
    public function test_user_can_register(): void
    {
        $this->seed(\Database\Seeders\CountrySeeder::class);
        $phone = $this->faker->unique()->numerify('#########');

        $response = $this->withHeaders([
            'user-type' => 'client',
            'agent-token' => 'test-token',
        ])->postJson('/api/app/client/auth/register', [
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $phone,
            'phone_code' => '966',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertStatus(200);
        $user = User::where('phone', $phone)->first();
        $this->assertNotNull($user);

        // Verify
        $verifyResponse = $this->withHeaders([
            'user-type' => 'client',
            'agent-token' => 'test-token',
        ])->postJson('/api/app/client/auth/verify', [
            'auth' => $phone,
            'phone_code' => '966',
            'code' => $user->reset_code,
        ]);
        $verifyResponse->assertStatus(200);

        // Get Authorization token (from either verify or register)
        $token = $verifyResponse->json('data.token') ?? $response->json('data.token');

        // Logout
        $logoutResponse = $this->withHeaders([
            'user-type' => 'client',
            'agent-token' => 'test-token',
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/app/client/auth/logout');
        $logoutResponse->assertStatus(200);

        // Login
        $loginResponse = $this->withHeaders([
            'user-type' => 'client',
            'agent-token' => 'test-token',
        ])->postJson('/api/app/client/auth/login', [
            'auth' => $phone,
            'phone_code' => '966',
            'password' => 'password',
        ]);
        $loginResponse->assertStatus(200);
    }
}
