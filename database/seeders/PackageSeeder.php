<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PackageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
     public function run(): void
    {
        DB::transaction(function () {

            $packageId = DB::table('packages')->insertGetId([
                'price' => 40.00,
                'duration' => 1,
            ]);

            DB::table('package_translations')->insert([
                'package_id' => $packageId,
                'locale' => 'ar',
                'name' => 'مميز',
                'description' => 'باقة مخصصة توفر ميزات إضافية داخل النظام، توصيل مجاني، خصومات حصرية، كوبونات خاصة',
            ]);

            DB::table('package_translations')->insert([
                'package_id' => $packageId,
                'locale' => 'en',
                'name' => 'Premium',
                'description' => 'A special package that provides extra features, free delivery, exclusive discounts, and special coupons.',
            ]);

        });
    }
}
