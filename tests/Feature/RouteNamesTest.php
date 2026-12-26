<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteNamesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * route:cache fails on a repeated name, and the production containers cache
     * the routes when they start.
     */
    public function test_every_route_name_is_used_once(): void
    {
        $repeated = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => $route->getName() && ! str_ends_with($route->getName(), '.'))
            ->groupBy(fn ($route) => $route->getName())
            ->filter(fn ($routes) => $routes->count() > 1)
            ->map(fn ($routes) => $routes->map->uri()->all());

        $this->assertSame([], $repeated->all());
    }

    public function test_the_routes_can_be_cached(): void
    {
        $this->assertNotEmpty(Route::getRoutes()->compile()['attributes']);
    }

    /**
     * The permissions table stores the names of the admin routes, so those names
     * have no prefix and must not change.
     */
    public function test_admin_route_names_match_the_stored_permissions(): void
    {
        $this->assertSame(url('/api/dashboard/admin/products'), route('products.index'));
        $this->assertSame(url('/api/dashboard/admin/products/statistics'), route('products.statistics'));
        $this->assertSame(url('/api/dashboard/admin/orders/7'), route('orders.show', 7));
        $this->assertSame(url('/api/dashboard/admin/withdrawals'), route('withdrawals.index'));
    }

    public function test_a_guest_gets_401_without_a_json_header(): void
    {
        $this->get('/api/dashboard/admin/products', ['user-type' => 'admin'])
            ->assertUnauthorized()
            ->assertJsonPath('status', 'fail');
    }

    /**
     * Caching gives a route without a name a random one, such as generated::x1Y2.
     */
    public function test_the_permission_seeder_skips_generated_names(): void
    {
        config(['cache.stores.redis' => ['driver' => 'array'], 'translatable.locales' => ['en']]);
        $this->useCachedRoutes();

        $this->seed(PermissionSeeder::class);

        $names = Permission::withoutGlobalScopes()->pluck('back_route_name');
        $this->assertContains('products.index', $names);
        $this->assertSame([], $names->filter(fn ($name) => str_contains($name, 'generated::'))->values()->all());
    }

    public function test_the_permission_check_treats_a_generated_name_as_no_name(): void
    {
        $this->actingAs(User::factory()->create(['user_type' => UserType::ADMIN, 'is_active' => true]), 'api');
        $request = Request::create('/api/dashboard/admin/profile');
        $request->setRouteResolver(fn () => Route::get('/unnamed', fn () => 'ok')->name('generated::x1Y2'));

        $response = (new PermissionMiddleware)->handle($request, fn () => response('allowed'));

        $this->assertSame('allowed', $response->getContent());
    }

    private function useCachedRoutes(): void
    {
        $this->app['router']->setCompiledRoutes(Route::getRoutes()->compile());
    }
}
