<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The admin routes now check permissions. These routes had none in the table, so no
 * role could be given access to them. The names match what PermissionSeeder writes.
 */
return new class extends Migration
{
    /** route name => [front name, English, Arabic, permission that covered it so far] */
    private const PERMISSIONS = [
        'activities.index'                => ['activities/show-all', 'Get all activities', 'عرض سجل النشاط', null],
        'activities.show'                 => ['activities/show', 'Show activities', 'عرض تفاصيل نشاط', null],
        'activities.destroy'              => ['activities/delete', 'Delete activities', 'حذف نشاط من السجل', null],
        'profile-update-requests.index'   => ['profile-update-requests/show-all', 'Get all vendor profile requests', 'عرض طلبات تعديل بيانات التجار', null],
        'profile-update-requests.show'    => ['profile-update-requests/show', 'Show vendor profile request', 'عرض طلب تعديل بيانات تاجر', null],
        'profile-update-requests.approve' => ['profile-update-requests.approve', 'Approve vendor profile request', 'قبول طلب تعديل بيانات تاجر', null],
        'profile-update-requests.reject'  => ['profile-update-requests.reject', 'Reject vendor profile request', 'رفض طلب تعديل بيانات تاجر', null],
        'profile-update-requests.destroy' => ['profile-update-requests/delete', 'Delete vendor profile request', 'حذف طلب تعديل بيانات تاجر', null],
        'vendors.update-profile'          => ['vendors-profile/edit', 'Update vendor profile', 'تعديل بيانات تاجر', 'vendors.update'],
        'products.product-statistics'     => ['products.product-statistics', 'Product statistics', 'إحصائيات منتج', 'products.statistics'],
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

        foreach (self::PERMISSIONS as $name => [$frontName, $english, $arabic, $coveredBy]) {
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

            $roles = DB::table('permission_role')
                ->where('permission_id', $existing->get($coveredBy))
                ->pluck('role_id')
                ->merge($fullRoles)
                ->unique();

            DB::table('permission_role')->insert(
                $roles->map(fn ($role) => ['role_id' => $role, 'permission_id' => $id])->values()->all()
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
