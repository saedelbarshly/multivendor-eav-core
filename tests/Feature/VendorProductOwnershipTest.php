<?php

namespace Tests\Feature;

use App\Enums\InventoryType;
use App\Enums\ProductType;
use App\Enums\UnitType;
use App\Enums\UserType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Feature;
use App\Models\FeatureValue;
use App\Models\Merchant;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VendorProductOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private const VENDOR = '/api/dashboard/vendor';

    private User $vendor;

    private User $otherVendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Merchant::factory()->create()->user;
        $this->otherVendor = Merchant::factory()->create()->user;

        $this->withHeader('user-type', UserType::VENDOR->value);
        $this->actingAs($this->vendor, 'api');
    }

    #[DataProvider('productRoutes')]
    public function test_a_product_of_another_vendor_is_not_found(string $method, string $url, ?string $payload = null): void
    {
        $catalog = $this->catalogOf($this->otherVendor);
        $payload = $this->payload($payload);
        $before = $this->catalogTables();

        $response = $this->json($method, $this->url($url, $catalog), $payload);

        $this->assertSame(404, $response->status(), $response->content());
        $response->assertJsonPath('status', 'fail')->assertJsonPath('data', null);
        $this->assertEquals($before, $this->catalogTables());
    }

    #[DataProvider('productRoutes')]
    public function test_a_vendor_can_use_every_route_on_their_own_product(string $method, string $url, ?string $payload = null): void
    {
        $catalog = $this->catalogOf($this->vendor);

        $response = $this->json($method, $this->url($url, $catalog), $this->payload($payload));

        $this->assertTrue($response->isSuccessful(), $response->content());
    }

    public static function productRoutes(): array
    {
        return [
            'show'                        => ['GET', '/products/{simple}'],
            'update'                      => ['PUT', '/products/{simple}', 'product'],
            'delete'                      => ['DELETE', '/products/{simple}'],
            'toggle active'               => ['PATCH', '/products/{simple}/toggle-active'],
            'toggle return'               => ['PATCH', '/products/{simple}/toggle-return'],
            'toggle exchange'             => ['PATCH', '/products/{simple}/toggle-exchange'],
            'toggle recommended'          => ['PATCH', '/products/{simple}/toggle-recommended'],
            'price'                       => ['POST', '/products/{simple}/price', 'price'],
            'offer'                       => ['POST', '/products/{simple}/offer', 'offer'],
            'deactivate offer'            => ['PATCH', '/products/{simple}/offer/{offer}/deactive'],
            'inventory'                   => ['POST', '/products/{simple}/inventory', 'inventory'],
            'ratings'                     => ['GET', '/products/{simple}/ratings'],
            'statistics'                  => ['GET', '/products/statistics/{simple}'],
            'price history'               => ['GET', '/products/product/{simple}/get-prices'],
            'offer history'               => ['GET', '/products/product/{simple}/get-offers'],
            'inventory history'           => ['GET', '/products/product/{simple}/get-inventories'],
            'movement history'            => ['GET', '/products/product/{simple}/get-inventory-movements'],
            'variant price history'       => ['GET', '/products/variant/{variant}/get-prices'],
            'variant offer history'       => ['GET', '/products/variant/{variant}/get-offers'],
            'variant inventory history'   => ['GET', '/products/variant/{variant}/get-inventories'],
            'variant movement history'    => ['GET', '/products/variant/{variant}/get-inventory-movements'],
            'variants'                    => ['GET', '/products/{variable}/variants'],
            'add variant'                 => ['POST', '/products/{variable}/variants', 'variant'],
            'show variant'                => ['GET', '/products/{variable}/variants/{variant}'],
            'update variant'              => ['PUT', '/products/{variable}/variants/{variant}', 'variant'],
            'delete variant'              => ['DELETE', '/products/{variable}/variants/{variant}'],
            'toggle active variant'       => ['PATCH', '/products/{variable}/variants/{variant}/toggle-active'],
            'variant price'               => ['POST', '/products/{variable}/variants/{variant}/price', 'price'],
            'variant offer'               => ['POST', '/products/{variable}/variants/{variant}/offer', 'offer'],
            'variant inventory'           => ['POST', '/products/{variable}/variants/{variant}/inventory', 'inventory'],
        ];
    }

    public function test_a_variant_of_another_vendor_is_not_found_under_an_own_product(): void
    {
        $own = $this->catalogOf($this->vendor);
        $foreign = $this->catalogOf($this->otherVendor);

        $this->getJson(self::VENDOR . "/products/{$own['variable']}/variants/{$foreign['variant']}")->assertNotFound();
        $this->patchJson(self::VENDOR . "/products/{$own['variable']}/variants/{$foreign['variant']}/toggle-active")->assertNotFound();

        $this->assertDatabaseHas('variants', ['id' => $foreign['variant'], 'is_active' => true]);
    }

    /**
     * Every word except "product" reads the history of a variant, so an own product
     * with the same id must not open it.
     */
    #[DataProvider('wordsForAVariant')]
    public function test_the_history_checks_the_owner_of_the_record_it_reads(string $model): void
    {
        $foreign = $this->catalogOf($this->otherVendor);
        $own = Product::forceCreate(['id' => 500, 'user_id' => $this->vendor->id]);
        Variant::whereKey($foreign['variant'])->update(['id' => $own->id]);

        $this->getJson(self::VENDOR . "/products/$model/{$own->id}/get-prices")->assertNotFound();
    }

    public static function wordsForAVariant(): array
    {
        return [['variant'], ['Product'], ['products']];
    }

    public function test_the_list_without_pagination_has_only_own_products(): void
    {
        $own = $this->catalogOf($this->vendor);
        $this->catalogOf($this->otherVendor);
        $url = self::VENDOR . '/products/without-pagination';

        $ids = $this->getJson($url)->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing([$own['simple'], $own['variable']], $ids);
        $this->getJson("$url?filters[user_id]={$this->otherVendor->id}")->assertOk()->assertJsonPath('data', []);
    }

    public function test_the_ratings_are_those_of_the_product_in_the_url(): void
    {
        ['simple' => $id, 'variable' => $otherId] = $this->catalogOf($this->vendor);
        foreach ([[$id, 5], [$id, 2], [$otherId, 1]] as [$product, $rating]) {
            Product::find($product)->ratings()->create(['rating' => $rating, 'review' => "Rated $rating"]);
        }

        $this->getJson(self::VENDOR . "/products/$id/ratings")
            ->assertOk()
            ->assertJsonPath('data.totalRate', 2)
            ->assertJsonPath('data.averageRating', 3.5)
            ->assertJsonPath('data.comments.*.review', ['Rated 5', 'Rated 2']);
    }

    /**
     * For a route that is added later.
     */
    public function test_every_vendor_product_route_has_the_owner_check(): void
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/dashboard/vendor/products/') && $route->parameterNames())
            ->reject(fn ($route) => in_array('product_owner', $route->gatherMiddleware(), true))
            ->map->uri();

        $this->assertSame([], $open->values()->all());
    }

    #[DataProvider('dashboards')]
    public function test_the_offer_in_the_url_is_deactivated(string $dashboard): void
    {
        $this->actingIn($dashboard);
        $product = $this->productWithOffer();
        $offer = $product->offers()->create(['discount' => 5]);

        $this->patchJson("/api/dashboard/$dashboard/products/{$product->id}/offer/{$offer->id}/deactive")
            ->assertOk()
            ->assertJsonPath('data.id', $offer->id)
            ->assertJsonPath('data.is_active', false);

        $this->assertSame([$offer->id], Offer::where('is_active', false)->pluck('id')->all());
    }

    #[DataProvider('dashboards')]
    public function test_an_offer_of_another_product_is_not_deactivated(string $dashboard): void
    {
        $this->actingIn($dashboard);
        [$first, $second] = [$this->productWithOffer(), $this->productWithOffer()];

        $this->patchJson("/api/dashboard/$dashboard/products/{$first->id}/offer/{$second->offers()->value('id')}/deactive")
            ->assertNotFound();

        $this->assertSame(0, Offer::where('is_active', false)->count());
    }

    public static function dashboards(): array
    {
        return [['vendor'], ['admin']];
    }

    private function actingIn(string $dashboard): void
    {
        if ($dashboard === 'admin') {
            $this->withHeader('user-type', UserType::ADMIN->value);
            $this->actingAs(User::factory()->create(['user_type' => UserType::ADMIN, 'is_active' => true, 'is_super' => true]), 'api');
        }
    }

    private function productWithOffer(): Product
    {
        $product = Product::create(['user_id' => $this->vendor->id]);
        $product->offers()->create(['discount' => 10]);

        return $product;
    }

    /**
     * A simple product and a product with a variant, both with a full history.
     *
     * @return array<string, int> The ids for the placeholders in the urls
     */
    private function catalogOf(User $vendor): array
    {
        $simple = $this->product($vendor, ProductType::SIMPLE);
        $variable = $this->product($vendor, ProductType::VARIANT);
        $variant = $variable->variants()->create(['sku' => 'V-1']);

        foreach ([$simple, $variant] as $model) {
            $model->prices()->create(['price' => 100]);
            $model->offers()->create(['discount' => 10]);
            $inventory = $model->inventories()->create(['batch_number' => 'B-1', 'initial_quantity' => 5]);
            $model->inventoryMovements()->create(['inventory_id' => $inventory->id, 'type' => InventoryType::IN, 'quantity' => 5]);
        }

        return [
            'simple'   => $simple->id,
            'variable' => $variable->id,
            'variant'  => $variant->id,
            'offer'    => $simple->offers()->value('id'),
        ];
    }

    private function product(User $vendor, ProductType $type): Product
    {
        return Product::create([
            'user_id'      => $vendor->id,
            'product_type' => $type,
            'unit_type'    => UnitType::PIECE,
            'en'           => ['name' => 'Old name', 'description' => 'Old text'],
        ]);
    }

    private function url(string $url, array $ids): string
    {
        return self::VENDOR . preg_replace_callback('/{(\w+)}/', fn ($match) => $ids[$match[1]], $url);
    }

    private function payload(?string $name): array
    {
        return match ($name) {
            null        => [],
            'price'     => ['price' => 250],
            'offer'     => ['discount' => 20, 'start_at' => now()->format('Y-m-d'), 'end_at' => now()->addWeek()->format('Y-m-d')],
            'inventory' => ['initial_quantity' => 7, 'batch_number' => 'B-2'],
            'variant'   => [
                'features'  => [$this->feature()],
                'price'     => 250,
                'inventory' => ['initial_quantity' => 7, 'batch_number' => 'B-2'],
            ],
            'product'   => [
                'product_type' => ProductType::SIMPLE->value,
                'unit_type'    => UnitType::KG->value,
                'price'        => 250,
                'brand_id'     => Brand::create([])->id,
                'category_id'  => Category::create(['level' => 1])->id,
                'is_active'    => false,
                'en'           => ['name' => 'New name', 'description' => 'New text'],
                'ar'           => ['name' => 'اسم جديد', 'description' => 'وصف جديد'],
            ],
        };
    }

    private function feature(): array
    {
        $feature = Feature::create(['en' => ['name' => 'Size']]);
        $value = FeatureValue::create(['feature_id' => $feature->id, 'en' => ['value' => 'Large']]);

        return ['feature_id' => $feature->id, 'feature_value_id' => $value->id];
    }

    private function catalogTables(): array
    {
        $tables = [
            'products', 'product_translations', 'variants', 'variant_features',
            'prices', 'offers', 'inventories', 'inventory_movements',
        ];

        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->all(), array_combine($tables, $tables));
    }
}
