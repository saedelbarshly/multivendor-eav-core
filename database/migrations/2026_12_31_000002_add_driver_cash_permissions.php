<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Permissions for the driver cash routes. The names match what PermissionSeeder writes.
 */
return new class extends Migration
{
    /** route name => [front name, English, Arabic] */
    private const PERMISSIONS = [
        'driver-cash.index'    => ['driver-cash/show-all', 'Get all driver cash', 'عرض عهدة السائقين'],
        'driver-cash.show'     => ['driver-cash/show', 'Show driver cash', 'عرض عهدة سائق'],
        'driver-cash.handover' => ['driver-cash.handover', 'Record a driver cash handover', 'تسجيل توريد عهدة سائق'],
    ];

    public function up(): void
    {
        $existing = DB::table('permissions')->where('prefix', 'Admin')->pluck('id', 'back_route_name');

        // PermissionSeeder fills an empty table
        if ($existing->isEmpty()) {
            return;
        }

        // A role that had every permission keeps having every permission
        $fullRoles = DB::table('permission_role')
            ->whereIn('permission_id', $existing->values())
            ->groupBy('role_id')
            ->havingRaw('count(distinct permission_id) = ?', [$existing->unique()->count()])
            ->pluck('role_id');

        foreach (self::PERMISSIONS as $name => [$frontName, $english, $arabic]) {
            if ($existing->has($name)) {
                continue;
            }

            $id = DB::table('permissions')->insertGetId([
                'prefix'           => 'Admin',
                'front_route_name' => $frontName,
                'back_route_name'  => $name,
                'created_at'       => now(),
                'updated_at'       => now(),
            ]);

            foreach (config('translatable.locales') as $locale) {
                DB::table('permission_translations')->insert([
                    'permission_id' => $id,
                    'locale'        => $locale,
                    'name'          => $locale === 'ar' ? $arabic : $english,
                    'created_at'    => now(),
                    'updated_at'    => now(),
                ]);
            }

            DB::table('permission_role')->insert(
                $fullRoles->map(fn ($role) => ['role_id' => $role, 'permission_id' => $id])->all()
            );
        }

        // The list on the roles page is cached for a day
        rescue(fn () => Cache::store('redis')->forget('permissions_list'), report: false);
    }

    public function down(): void
    {
        DB::table('permissions')
            ->where('prefix', 'Admin')
            ->whereIn('back_route_name', array_keys(self::PERMISSIONS))
            ->delete();
    }
};
