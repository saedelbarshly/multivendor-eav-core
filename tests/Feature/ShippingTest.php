<?php

namespace Tests\Feature;

use App\Enums\InventoryType;
use App\Enums\ProductType;
use App\Enums\UnitType;
use App\Enums\UserType;
use App\Models\Cart;
use App\Models\Location;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The app can send the distance. Without it the server measures a straight
 * line. The client is at latitude 24 and everyone is on the same longitude, where a tenth of a degree is 11.12 km.
 * The price is 2 for each km, 5 for each vendor and 10 for the order.
 */
class ShippingTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private Location $home;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = User::factory()->create(['user_type' => UserType::CLIENT, 'is_active' => true]);
        $this->home = $this->locationOf($this->client, 24);
        Cart::create(['user_id' => $this->client->id]);
        $this->withHeaders(['user-type' => 'client', 'Agent-Token' => 'any-text']);
        $this->actingAs($this->client, 'api');
    }

    #[DataProvider('routes')]
    public function test_the_cart_and_the_order_have_the_same_price(array $vendors, float $distance, float $cost): void
    {
        foreach ($vendors as $latitude) {
            $this->addVendor($latitude);
        }

        $cart = $this->cart()->json('data');
        $this->assertEquals($distance, $cart['distance']);
        $this->assertEquals($cost, $cart['shipping_cost']);
        $this->order()->assertCreated();

        $this->assertEquals($cost, Payment::sole()->shipping_cost);
        $this->assertEqualsWithDelta($cart['total'], Payment::sole()->total, 0.02);
    }

    public static function routes(): array
    {
        return [
            'one vendor'                     => [[24.1], 11.12, 37.24],
            'the nearest vendor is the last' => [[24.1, 24.3], 33.36, 86.71],
            // 24.3, then 24.2, then 23.9, then home
            'vendors on both sides'          => [[23.9, 24.3, 24.2], 55.59, 136.19],
            'a vendor with no coordinates'   => [[24.1, null], 11.12, 42.24],
            'a vendor next door'             => [[24], 0, 15],
        ];
    }

    #[DataProvider('sentDistances')]
    public function test_the_distance_from_the_app_comes_first(mixed $distance, float $used, float $cost): void
    {
        $this->addVendor(24.1);

        $cart = $this->cart(['distance' => $distance])->json('data');
        $this->order(['distance' => $distance])->assertCreated();

        $this->assertEquals($used, $cart['distance']);
        $this->assertEquals($cost, $cart['shipping_cost']);
        $this->assertEquals($cost, Payment::sole()->shipping_cost);
    }

    public static function sentDistances(): array
    {
        return [
            'the way on the road' => [15.5, 15.5, 46],
            'zero is not a way'   => [0, 11.12, 37.24],
            'nothing sent'        => [null, 11.12, 37.24],
        ];
    }

    public function test_a_wrong_distance_is_refused(): void
    {
        $this->addVendor(24.1);

        foreach ([-1, 'far'] as $distance) {
            $this->getJson('/api/app/client/cart?distance=' . $distance)->assertStatus(422);
            $this->order(['distance' => $distance])->assertStatus(422);
        }
    }

    public function test_the_default_location_of_the_vendor_is_used(): void
    {
        $vendor = $this->addVendor(24.5);
        $vendor->locations()->update(['is_default' => false]);
        $this->locationOf($vendor, 24.1);

        $this->cart()->assertJsonPath('data.distance', 11.12);
    }

    public function test_a_pickup_order_has_no_shipping(): void
    {
        $this->addVendor(24.1);

        $this->cart(['delivery_method' => 'receive'])->assertJsonPath('data.shipping_cost', 0);
        $this->order(['delivery_method' => 'receive'])->assertCreated();

        $this->assertEquals(0, Payment::sole()->shipping_cost);
    }

    public function test_a_subscriber_ships_for_free(): void
    {
        $this->addVendor(24.1);
        Subscription::factory()->create(['user_id' => $this->client->id]);

        $this->cart()->assertJsonPath('data.shipping_cost', 0)->assertJsonPath('data.distance', 11.12);
        $this->order()->assertCreated();

        $this->assertEquals(0, Payment::sole()->shipping_cost);
    }

    public function test_the_cart_does_not_use_the_location_of_another_client(): void
    {
        $this->addVendor(24.1);
        $other = $this->locationOf(User::factory()->create(), 24.1);

        $this->cart(['location_id' => $other->id])->assertJsonPath('data.distance', 11.12);
    }

    public function test_a_cart_with_no_address_shows_the_fixed_fee(): void
    {
        $this->addVendor(24.1);
        $this->home->delete();

        $this->cart(['location_id' => null])
            ->assertJsonPath('data.shipping_cost', 10)
            ->assertJsonMissingPath('data.distance');
    }

    public function test_the_distance_between_equal_points_is_zero(): void
    {
        // Rounding makes the cosine of the first two a little above 1
        foreach ([17.18, 17.35, 24.7136] as $latitude) {
            $this->assertEqualsWithDelta(0, distance($latitude, 46, $latitude, 46), 0.001);
        }
    }

    private function locationOf(User $user, float $latitude): Location
    {
        return Location::create(['user_id' => $user->id, 'lat' => $latitude, 'lng' => 46]);
    }

    /** Puts one product of a new vendor in the cart */
    private function addVendor(?float $latitude): User
    {
        $vendor = Merchant::factory()->create()->user;
        if ($latitude !== null) {
            $this->locationOf($vendor, $latitude);
        }

        $product = Product::create([
            'user_id' => $vendor->id,
            'product_type' => ProductType::SIMPLE,
            'unit_type' => UnitType::PIECE,
            'en' => ['name' => 'Rice', 'description' => 'Rice'],
        ]);
        $product->prices()->create(['price' => 100]);
        $inventory = $product->inventories()->create(['batch_number' => 'B-1', 'initial_quantity' => 5]);
        $product->inventoryMovements()->create(['inventory_id' => $inventory->id, 'type' => InventoryType::IN, 'quantity' => 5]);
        Cart::sole()->items()->create(['vendor_id' => $vendor->id, 'product_id' => $product->id, 'quantity' => 1]);

        return $vendor;
    }

    private function cart(array $data = [])
    {
        return $this->getJson('/api/app/client/cart?' . http_build_query($data + ['location_id' => $this->home->id]))->assertOk();
    }

    private function order(array $data = [])
    {
        return $this->postJson('/api/app/client/orders', $data + [
            'location_id' => $this->home->id,
            'delivery_method' => 'delivery',
            'payment_method' => 'online',
        ]);
    }
}
