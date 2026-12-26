<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Http\Requests\Api\General\User\UserRequest;
use App\Models\Merchant;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/dashboard/admin';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('user-type', 'admin');
        config(['cache.stores.redis' => ['driver' => 'array']]);
    }

    public function test_a_supervisor_is_blocked_without_the_permission(): void
    {
        $this->actingAsSupervisor([]);

        $this->getJson(self::ADMIN . '/brands')->assertForbidden();
    }

    public function test_a_supervisor_can_do_only_what_the_role_allows(): void
    {
        $this->actingAsSupervisor(['brands.index']);

        $this->getJson(self::ADMIN . '/brands')->assertOk();
        $this->deleteJson(self::ADMIN . '/brands/1')->assertForbidden();
    }

    public function test_a_supervisor_without_a_role_is_blocked(): void
    {
        $this->actingAs($this->user(UserType::ADMIN), 'api');

        $this->getJson(self::ADMIN . '/brands')->assertForbidden();
    }

    public function test_a_super_admin_needs_no_permission(): void
    {
        $this->actingAs($this->superAdmin(), 'api');

        $this->getJson(self::ADMIN . '/brands')->assertOk();
    }

    #[DataProvider('routesForEverySupervisor')]
    public function test_every_supervisor_can_use_their_account_and_the_dropdowns(string $url): void
    {
        $this->actingAsSupervisor([]);

        $this->getJson(self::ADMIN . $url)->assertOk();
    }

    public static function routesForEverySupervisor(): array
    {
        return [['/profile'], ['/profile/permissions'], ['/notifications/unread-count'], ['/brands/list'], ['/roles/list']];
    }

    /**
     * These routes show or change the same data as a protected route.
     */
    #[DataProvider('routesThatShareAPermission')]
    public function test_other_routes_to_the_same_data_are_blocked_too(string $method, string $url): void
    {
        $this->actingAsSupervisor([]);

        $this->json($method, self::ADMIN . $url)->assertForbidden();
    }

    public static function routesThatShareAPermission(): array
    {
        return [
            'all orders'          => ['GET', '/orders/without-pagination'],
            'all returns'         => ['GET', '/returns/without-pagination'],
            'payment totals'      => ['GET', '/payments/statistics'],
            'product prices'      => ['GET', '/products/product/1/get-prices'],
            'product offers'      => ['GET', '/products/product/1/get-offers'],
            'product inventories' => ['GET', '/products/product/1/get-inventories'],
            'stock movements'     => ['GET', '/products/product/1/get-inventory-movements'],
            'product import'      => ['POST', '/excel/products/import'],
            'users to notify'     => ['GET', '/sender-notifications/users'],
            'activity log'        => ['GET', '/activities'],
            'activity models'     => ['GET', '/activities/models'],
            'one activity'        => ['GET', '/activities/show/1'],
            'delete an activity'  => ['DELETE', '/activities/delete/1'],
        ];
    }

    public function test_the_shared_permission_opens_the_route(): void
    {
        $this->actingAsSupervisor(['orders.index']);

        $this->getJson(self::ADMIN . '/orders/without-pagination')->assertOk();
    }

    public function test_every_route_behind_the_admin_check_has_the_permission_check(): void
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('admin', $route->gatherMiddleware(), true))
            ->reject(fn ($route) => in_array('permission', $route->gatherMiddleware(), true))
            ->map->uri();

        $this->assertSame([], $open->values()->all());
    }

    /**
     * Without a row in the permissions table nobody could give a supervisor access.
     * Managing the permissions themselves is for super admins only.
     */
    public function test_every_named_admin_route_has_a_permission_to_give(): void
    {
        $this->seedPermissions();

        $names = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('admin', $route->gatherMiddleware(), true) && $route->getName())
            ->map->getName()
            ->reject(fn ($name) => str_starts_with($name, 'permissions.') || str_contains($name, 'generated::'));

        $this->assertSame([], $names->diff(Permission::withoutGlobalScopes()->pluck('back_route_name'))->values()->all());
    }

    public function test_the_sidebar_shows_only_the_permissions_of_the_role(): void
    {
        $this->permission('orders.index');
        $supervisor = $this->actingAsSupervisor(['brands.index']);

        $this->getJson(self::ADMIN . '/permissions/sidebar')->assertOk()->assertJsonPath('data', ['brands' => ['index']]);

        // A change to the role shows up right away
        $supervisor->role->permissions()->attach($this->permission('coupons.index'));
        $this->getJson(self::ADMIN . '/permissions/sidebar')->assertJsonPath('data.coupons', ['index']);
    }

    public function test_the_sidebar_shows_everything_to_a_super_admin(): void
    {
        $this->permission('orders.index');
        $this->permission('brands.index');
        $this->actingAs($this->superAdmin(), 'api');

        $this->getJson(self::ADMIN . '/permissions/sidebar')->assertJsonPath('data', ['orders' => ['index'], 'brands' => ['index']]);
    }

    /**
     * Otherwise "edit clients" would be enough to lock out or take over an admin.
     */
    #[DataProvider('userRoutes')]
    public function test_a_user_route_accepts_only_users_of_its_type(string $resource, UserType $type): void
    {
        $this->actingAsSupervisor(["$resource.toggle", "$resource.destroy"]);

        foreach ([$this->superAdmin(), $this->user($type === UserType::VENDOR ? UserType::CLIENT : UserType::VENDOR)] as $other) {
            $this->patchJson(self::ADMIN . "/$resource/{$other->id}/toggle/banned")->assertNotFound();
            $this->deleteJson(self::ADMIN . "/$resource/{$other->id}")->assertNotFound();
            $this->assertFalse($other->fresh()->is_banned);
        }

        $right = $this->user($type);
        $this->patchJson(self::ADMIN . "/$resource/{$right->id}/toggle/banned")->assertOk();
        $this->assertTrue($right->fresh()->is_banned);
    }

    #[DataProvider('userRoutes')]
    public function test_a_user_form_always_saves_the_type_of_its_page(string $resource, UserType $type): void
    {
        $request = UserRequest::create(self::ADMIN . "/$resource", 'POST', ['user_type' => 'platform']);

        $request->prepareForValidation();

        $this->assertSame($type->value, $request->input('user_type'));
    }

    public static function userRoutes(): array
    {
        return [
            'clients'     => ['clients', UserType::CLIENT],
            'vendors'     => ['vendors', UserType::VENDOR],
            'drivers'     => ['drivers', UserType::DRIVER],
            'supervisors' => ['supervisors', UserType::ADMIN],
        ];
    }

    /**
     * For a database that already has its permissions, so that nobody loses access.
     */
    public function test_the_migration_adds_the_missing_permissions_to_the_right_roles(): void
    {
        $all = $this->role(['products.statistics', 'vendors.update', 'orders.index']);
        $products = $this->role(['products.statistics']);
        $orders = $this->role(['orders.index']);

        $this->addMissingPermissions();
        $this->addMissingPermissions();

        $this->assertSame(1, Permission::withoutGlobalScopes()->where('back_route_name', 'activities.index')->count());
        $this->assertEqualsCanonicalizing(['products.statistics', 'products.product-statistics'], $this->permissionsOf($products));
        $this->assertSame(['orders.index'], $this->permissionsOf($orders));
        $this->assertContains('activities.destroy', $this->permissionsOf($all));
        $this->assertContains('vendors.update-profile', $this->permissionsOf($all));
        $this->assertContains('profile-update-requests.approve', $this->permissionsOf($all));
    }

    public function test_the_migration_leaves_an_empty_table_to_the_seeder(): void
    {
        $this->addMissingPermissions();

        $this->assertSame(0, Permission::withoutGlobalScopes()->count());
    }

    public function test_the_seeder_does_not_repeat_what_the_migration_added(): void
    {
        $this->permission('orders.index');
        $this->addMissingPermissions();

        $this->seedPermissions();

        $repeated = Permission::withoutGlobalScopes()->where('back_route_name', '!=', 'orders.index')->pluck('back_route_name')->duplicates();
        $this->assertSame([], $repeated->values()->all());
    }

    private function addMissingPermissions(): void
    {
        (require database_path('migrations/2026_12_26_000002_add_missing_admin_permissions.php'))->up();
    }

    private function permissionsOf(Role $role): array
    {
        return $role->permissions()->withoutGlobalScopes()->pluck('back_route_name')->all();
    }

    private function user(UserType $type): User
    {
        $user = User::factory()->create(['user_type' => $type, 'is_active' => true, 'status' => UserStatus::ACCEPTED]);

        if ($type === UserType::VENDOR) {
            Merchant::factory()->create(['user_id' => $user->id]);
        }

        return $user;
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['user_type' => UserType::ADMIN, 'is_active' => true, 'is_super' => true]);
    }

    private function actingAsSupervisor(array $permissions): User
    {
        $supervisor = $this->user(UserType::ADMIN);
        $supervisor->update(['role_id' => $this->role($permissions)->id]);
        $this->actingAs($supervisor, 'api');

        return $supervisor;
    }

    private function role(array $permissions): Role
    {
        $role = Role::create(['prefix' => 'admin', 'en' => ['name' => 'Supervisor']]);
        $role->permissions()->sync(array_map(fn ($name) => $this->permission($name)->id, $permissions));

        return $role;
    }

    private function permission(string $name): Permission
    {
        return Permission::withoutGlobalScopes()->firstOrCreate(['back_route_name' => $name], ['prefix' => 'Admin', 'front_route_name' => $name]);
    }

    private function seedPermissions(): void
    {
        config(['translatable.locales' => ['en']]);
        $this->seed(PermissionSeeder::class);
    }
}
