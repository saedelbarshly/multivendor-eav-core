<?php

namespace Database\Seeders;

use Illuminate\Support\Str;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class FeatureSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $features = [

            [
                'translations' => [
                    'ar' => ['name' => 'المقاس'],
                    'en' => ['name' => 'Size'],
                ],
                'values' => [
                    ['is_active' => 1, 'ar' => 'صغير', 'en' => 'Small'],
                    ['is_active' => 1, 'ar' => 'متوسط', 'en' => 'Medium'],
                    ['is_active' => 1, 'ar' => 'كبير', 'en' => 'Large'],
                ],
            ],
            [
                'translations' => [
                    'ar' => ['name' => 'اللون'],
                    'en' => ['name' => 'color'],
                ],
                'values' => [
                    ['is_active' => 1, 'ar' => 'أحمر', 'en' => 'Red', 'hex_color' => '#FF0000'],
                    ['is_active' => 1, 'ar' => 'أزرق', 'en' => 'Blue', 'hex_color' => '#0000FF'],
                    ['is_active' => 1, 'ar' => 'أخضر', 'en' => 'Green', 'hex_color' => '#00FF00'],
                    ['is_active' => 1, 'ar' => 'أصفر', 'en' => 'Yallow', 'hex_color' => '#FFFF00'],
                ],
            ],
            [
                'translations' => [
                    'ar' => ['name' => 'الخامة'],
                    'en' => ['name' => 'Fabric'],
                ],
                'values' => [
                    ['is_active' => 1, 'ar' => 'قطن',     'en' => 'Cotton'],
                    ['is_active' => 1, 'ar' => 'بوليستر', 'en' => 'Polyester'],
                    ['is_active' => 1, 'ar' => 'كتان',    'en' => 'Linen'],
                    ['is_active' => 1, 'ar' => 'صوف',     'en' => 'Wool'],
                    ['is_active' => 1, 'ar' => 'حرير',    'en' => 'Silk'],
                ],
            ]

        ];

        foreach ($features as $featureData) {
            $feature = DB::table('features')->insertGetId([
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($featureData['translations'] as $locale => $trans) {
                DB::table('feature_translations')->insert([
                    'feature_id' => $feature,
                    'locale' => $locale,
                    'name' => $trans['name'],
                ]);
            }

            foreach ($featureData['values'] as $valueData) {
                $featureValueId = DB::table('feature_values')->insertGetId([
                    'feature_id' => $feature,
                    'hex_color' => $valueData['hex_color'] ?? null,
                    'is_active' => $valueData['is_active'],
                ]);

                DB::table('feature_value_translations')->insert([
                    [
                        'feature_value_id' => $featureValueId,
                        'locale' => 'ar',
                        'value' => $valueData['ar'],
                    ],
                    [
                        'feature_value_id' => $featureValueId,
                        'locale' => 'en',
                        'value' => $valueData['en'],
                    ],
                ]);
            }
        }
    }
}
