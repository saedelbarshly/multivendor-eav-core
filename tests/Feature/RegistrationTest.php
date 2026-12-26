<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Models\User;
use Database\Seeders\CountrySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CountrySeeder::class);
    }

    /**
     * Admins are added from the dashboard, and drivers have their own
     * registration that waits for approval.
     */
    #[DataProvider('typesThatCannotRegister')]
    public function test_public_registration_rejects_other_user_types(string $userType): void
    {
        $this->register($userType)->assertStatus(422);

        $this->assertDatabaseCount('users', 0);
    }

    public static function typesThatCannotRegister(): array
    {
        return [
            'admin'    => ['admin'],
            'driver'   => ['driver'],
            'guest'    => ['guest'],
            'platform' => ['platform'],
        ];
    }

    #[DataProvider('typesThatCanRegister')]
    public function test_clients_and_vendors_can_register(string $userType): void
    {
        $this->register($userType)->assertOk();

        $this->assertSame(UserType::from($userType), User::sole()->user_type);
    }

    public static function typesThatCanRegister(): array
    {
        return [
            'client' => ['client'],
            'vendor' => ['vendor'],
        ];
    }

    public function test_registration_ignores_fields_the_user_must_not_set(): void
    {
        $this->register('client', [
            'user_type'         => 'admin',
            'is_super'          => true,
            'status'            => 'accepted',
            'email_verified_at' => '2026-01-01 00:00:00',
            'phone_verified_at' => '2026-01-01 00:00:00',
        ])->assertOk();

        $user = User::sole();

        $this->assertSame(UserType::CLIENT, $user->user_type);
        $this->assertFalse($user->is_super);
        $this->assertNull($user->status);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->phone_verified_at);
    }

    public function test_registration_saves_the_profile_fields(): void
    {
        $this->register('client', [
            'username' => 'sara',
            'birthday' => '1995-04-20',
            'locale'   => 'en',
        ])->assertOk();

        $this->assertDatabaseHas('users', [
            'name'       => 'Sara',
            'email'      => 'sara@example.com',
            'phone'      => '512345678',
            'phone_code' => '966',
            'username'   => 'sara',
            'birthday'   => '1995-04-20',
            'locale'     => 'en',
            'is_active'  => true,
        ]);
    }

    private function register(string $userType, array $extra = []): TestResponse
    {
        return $this->withHeaders([
            'user-type'   => $userType,
            'agent-token' => 'test-token',
        ])->postJson('/api/app/client/auth/register', $extra + [
            'name'                  => 'Sara',
            'email'                 => 'sara@example.com',
            'phone'                 => '512345678',
            'phone_code'            => '966',
            'password'              => 'password',
            'password_confirmation' => 'password',
        ]);
    }
}
