<?php

namespace Tests\Feature;

use App\Enums\BillingType;
use App\Enums\SubscriptionStatus;
use App\Enums\UserType;
use App\Models\Merchant;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Every vendor route rejects requests without this header
        $this->withHeader('user-type', UserType::VENDOR->value);
    }

    /**
     * Test that commission-based vendor can access protected routes without subscription
     */
    public function test_commission_vendor_can_access_without_subscription()
    {
        // Create a commission-based vendor
        $user = User::factory()->create([
            'user_type' => UserType::VENDOR,
            'is_active' => true,
            'is_banned' => false,
        ]);

        $merchant = Merchant::factory()->create([
            'user_id' => $user->id,
            'billing_type' => BillingType::COMMISSION,
        ]);

        // Act as this user
        $this->actingAs($user, 'api');

        // Try to access a protected route (adjust route as needed)
        $response = $this->getJson('/api/dashboard/vendor/products');

        // Should be successful (200 or 404 if no products, but not 403)
        $this->assertNotEquals(403, $response->status());
    }

    /**
     * Test that subscription vendor with active subscription can access protected routes
     */
    public function test_subscription_vendor_with_active_subscription_can_access()
    {
        // Create a subscription-based vendor
        $user = User::factory()->create([
            'user_type' => UserType::VENDOR,
            'is_active' => true,
            'is_banned' => false,
        ]);

        $merchant = Merchant::factory()->create([
            'user_id' => $user->id,
            'billing_type' => BillingType::SUBSCRIPTION,
        ]);

        // Create an active subscription
        Subscription::factory()->create([
            'user_id' => $user->id,
            'status' => SubscriptionStatus::ACTIVE,
            'start_at' => now()->subDays(5),
            'end_at' => now()->addDays(25),
        ]);

        // Act as this user
        $this->actingAs($user, 'api');

        // Try to access a protected route
        $response = $this->getJson('/api/dashboard/vendor/products');

        // Should be successful
        $this->assertNotEquals(403, $response->status());
    }

    /**
     * Test that subscription vendor without subscription cannot access protected routes
     */
    public function test_subscription_vendor_without_subscription_cannot_access()
    {
        // Create a subscription-based vendor
        $user = User::factory()->create([
            'user_type' => UserType::VENDOR,
            'is_active' => true,
            'is_banned' => false,
        ]);

        $merchant = Merchant::factory()->create([
            'user_id' => $user->id,
            'billing_type' => BillingType::SUBSCRIPTION,
        ]);

        // No subscription created

        // Act as this user
        $this->actingAs($user, 'api');

        // Try to access a protected route
        $response = $this->getJson('/api/dashboard/vendor/products');

        // Should be forbidden
        $response->assertStatus(403);
        $response->assertJson([
            'status' => 'fail',
            'message' => 'You need an active subscription to perform this action',
        ]);
    }

    /**
     * Test that subscription vendor with expired subscription cannot access protected routes
     */
    public function test_subscription_vendor_with_expired_subscription_cannot_access()
    {
        // Create a subscription-based vendor
        $user = User::factory()->create([
            'user_type' => UserType::VENDOR,
            'is_active' => true,
            'is_banned' => false,
        ]);

        $merchant = Merchant::factory()->create([
            'user_id' => $user->id,
            'billing_type' => BillingType::SUBSCRIPTION,
        ]);

        // Create an expired subscription
        Subscription::factory()->create([
            'user_id' => $user->id,
            'status' => SubscriptionStatus::ACTIVE,
            'start_at' => now()->subDays(35),
            'end_at' => now()->subDays(5), // Expired 5 days ago
        ]);

        // Act as this user
        $this->actingAs($user, 'api');

        // Try to access a protected route
        $response = $this->getJson('/api/dashboard/vendor/products');

        // Should be forbidden
        $response->assertStatus(403);
        $response->assertJson([
            'status' => 'fail',
            'message' => 'You need an active subscription to perform this action',
        ]);
    }

    /**
     * Test that subscription vendor with cancelled subscription cannot access protected routes
     */
    public function test_subscription_vendor_with_cancelled_subscription_cannot_access()
    {
        // Create a subscription-based vendor
        $user = User::factory()->create([
            'user_type' => UserType::VENDOR,
            'is_active' => true,
            'is_banned' => false,
        ]);

        $merchant = Merchant::factory()->create([
            'user_id' => $user->id,
            'billing_type' => BillingType::SUBSCRIPTION,
        ]);

        // Create a cancelled subscription
        Subscription::factory()->create([
            'user_id' => $user->id,
            'status' => SubscriptionStatus::CANCELLED,
            'start_at' => now()->subDays(10),
            'end_at' => now()->addDays(20),
        ]);

        // Act as this user
        $this->actingAs($user, 'api');

        // Try to access a protected route
        $response = $this->getJson('/api/dashboard/vendor/products');

        // Should be forbidden
        $response->assertStatus(403);
        $response->assertJson([
            'status' => 'fail',
            'message' => 'You need an active subscription to perform this action',
        ]);
    }

    /**
     * Test that non-vendor users cannot access vendor routes
     */
    public function test_non_vendor_cannot_access()
    {
        // Create a regular user (not vendor)
        $user = User::factory()->create([
            'user_type' => UserType::CLIENT,
            'is_active' => true,
            'is_banned' => false,
        ]);

        // Act as this user
        $this->actingAs($user, 'api');

        // Try to access a protected route
        $response = $this->getJson('/api/dashboard/vendor/products');

        // Should be forbidden
        $response->assertStatus(403);
    }

    /**
     * Test that vendor without merchant profile cannot access
     */
    public function test_vendor_without_merchant_profile_cannot_access()
    {
        // Create a vendor without merchant profile
        $user = User::factory()->create([
            'user_type' => UserType::VENDOR,
            'is_active' => true,
            'is_banned' => false,
        ]);

        // No merchant created

        // Act as this user
        $this->actingAs($user, 'api');

        // Try to access a protected route
        $response = $this->getJson('/api/dashboard/vendor/products');

        // Should return 404
        $response->assertStatus(404);
        $response->assertJson([
            'status' => 'fail',
            'message' => 'Merchant profile not found',
        ]);
    }

    /**
     * Test that unauthenticated users cannot access
     */
    public function test_unauthenticated_user_cannot_access()
    {
        // Don't authenticate

        // Try to access a protected route
        $response = $this->getJson('/api/dashboard/vendor/products');

        // Should be unauthorized
        $response->assertStatus(401);
    }
}
