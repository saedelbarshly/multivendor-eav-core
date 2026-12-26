<?php

namespace Database\Seeders;

use App\Enums\UserType;
use App\Models\Role;
use App\Models\User;
use App\Models\Permission;
use Illuminate\Support\Str;
use Illuminate\Database\Seeder;
use App\Models\PermissionTranslation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Cache;
use App\Services\General\TranslationService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissionsData = [];
        $routeCollection = Route::getRoutes();

        $patterns = [
            '.index'    => ['suffix' => '/show-all', 'name' => 'get all '],
            '.store'    => ['suffix' => '/add', 'name' => 'add '],
            '.show'     => ['suffix' => '/show', 'name' => 'show '],
            '.update_'  => ['suffix' => '/edit', 'name' => 'update '],
            '.update'   => ['suffix' => '/edit', 'name' => 'update '],
            '.destroy'  => ['suffix' => '/delete', 'name' => 'delete '],
            '.get'      => ['suffix' => '/show', 'name' => 'show '],
        ];

        // Get allowed admin types from User model
        $adminTypes = array_keys(User::$ADMINS);

        foreach ($routeCollection as $index => $route) {
            $action = $route->getActionName();
            $routeName = $route->getName();

            // Cached routes without a name get a random one, such as generated::x1Y2
            if (!$routeName || Str::contains($routeName, 'generated::') || !Str::startsWith($action, 'App\\Http\\Controllers\\Api\\Dashboard')) {
                continue;
            }

            // Everyone has their own profile, and only super admins manage permissions
            if (Str::startsWith($routeName, ['profile.', 'permissions.'])) {
                continue;
            }

            // Extract prefix from action
            $prefix = extractPrefixFromAction($action ?? '');

            // Skip if prefix is not in the allowed admin types
            if (!$prefix || !in_array(strtolower($prefix), $adminTypes)) {
                continue;
            }

            $used = false;
            foreach ($patterns as $pattern => $data) {
                if (Str::contains($routeName, $pattern)) {
                    $used = true;
                    $trimmed = Str::replace($pattern, '', $routeName);
                    $permissionsData[$index] = [
                        'back_name'     => $routeName,
                        'front_name'    => $trimmed . $data['suffix'],
                        'name'          => $data['name'] . $trimmed,
                        'prefix'        => $prefix,
                    ];
                    break;
                }
            }

            if (!$used) {
                $permissionsData[$index] = [
                    'back_name'     => $routeName,
                    'front_name'    => $routeName,
                    'name'          => $routeName,
                    'prefix'        => $prefix,
                ];
            }
        }

        foreach ($permissionsData as $perm) {
            $permission = Permission::withoutGlobalScope('prefix')->firstOrCreate([
                'front_route_name' => $perm['front_name'],
                'back_route_name' => $perm['back_name'],
                'prefix' => $perm['prefix'],
            ]);

            foreach (config('translatable.locales') as $locale) {
                $name = $this->transformRouteName($perm['name']);

                PermissionTranslation::firstOrCreate(
                    [
                        'locale' => $locale,
                        'permission_id' => $permission->id,
                    ],
                    [
                        'name' => $locale !== 'en'
                            ? (new TranslationService())->apiTranslate($name, $locale)
                            : $name,
                    ]
                );
            }
        }
        $this->createRoles();
        $this->createSuperAdmin();

        // Clear permission caches from Redis
        Cache::store('redis')->forget('permissions_list');
    }

    private function transformRouteName(string $routeName): string
    {
        return collect(explode('.', $routeName))
            ->map(fn($part) => ucfirst($part))
            ->implode(' ');
    }

    private function createRoles()
    {
        $admins    = User::$ADMINS ?? ['Admin'];
        foreach ($admins as $admin) {
            $permission_ids = Permission::withoutGlobalScope('prefix')->where('prefix', $admin)->pluck('id')->toArray();
            if (empty($permission_ids)) continue;
            $role = Role::whereTranslation('name', lcfirst($admin), 'en')->first();
            if (! $role) {
                $data = ['en' => ['name' => lcfirst($admin)]];
                foreach (config('translatable.locales') as $locale) {
                    if ($locale != 'en') $data[$locale] = ['name' => (new TranslationService())->apiTranslate(lcfirst($admin), $locale)];
                }
                $role = Role::create($data + ['prefix' => strtolower($admin)]);
            }
            $role->permissions()->sync($permission_ids);
        }
    }

    private function createSuperAdmin()
    {
        // Get the admin role
        $adminRole = Role::whereTranslation('name', 'admin', 'en')->first();
        
        if (!$adminRole) {
            return;
        }

        // Find the existing admin user and assign the role
        $admin = User::where('user_type',UserType::ADMIN)->where('is_super',1)->first();
        
        if ($admin) {
            $admin->update([
                'role_id' => $adminRole->id,
            ]);
        }
    }
}
