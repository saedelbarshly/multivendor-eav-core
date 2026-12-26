<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BrandSeeder extends Seeder
{
    public function run(): void
    {
        $brands = [

            // ===============================
            // Heavy Industries & Construction
            // ===============================
            ['en' => 'Saudi Binladin Group', 'ar' => 'مجموعة بن لادن السعودية'],
            ['en' => 'Zamil Steel', 'ar' => 'حديد الزامل'],
            ['en' => 'Alfanar', 'ar' => 'الفنار'],
            ['en' => 'SABIC Construction', 'ar' => 'سابك للإنشاءات'],
            ['en' => 'Arabian Cement', 'ar' => 'الإسمنت العربية'],
            ['en' => 'El Seif Engineering', 'ar' => 'السيف للهندسة'],
            ['en' => 'Saudi Oger', 'ar' => 'سعودي أوجيه'],

            // =================================
            // Productive Families & Handicrafts
            // =================================
            ['en' => 'Najd Handicrafts', 'ar' => 'حرف نجد'],
            ['en' => 'Saudi Heritage', 'ar' => 'التراث السعودي'],
            ['en' => 'Traditional Touch', 'ar' => 'لمسة تراثية'],
            ['en' => 'Desert Loom', 'ar' => 'نول الصحراء'],
            ['en' => 'Asalah Crafts', 'ar' => 'حرف الأصالة'],

            // =====================
            // Consumer Industries
            // =====================
            ['en' => 'Almarai Consumer', 'ar' => 'المراعي الاستهلاكية'],
            ['en' => 'Savola Group', 'ar' => 'مجموعة صافولا'],
            ['en' => 'Panda Manufacturing', 'ar' => 'باندا للتصنيع'],
            ['en' => 'Nada Industries', 'ar' => 'نادك الصناعية'],
            ['en' => 'Othaim Industries', 'ar' => 'العثيم الصناعية'],

            // ==================
            // Food Manufacturing
            // ==================
            ['en' => 'Al Kabeer Foods', 'ar' => 'الأطعمة الكبرى'],
            ['en' => 'Goody Food', 'ar' => 'قودي الغذائية'],
            ['en' => 'Halwani Bros', 'ar' => 'إخوان حلواني'],
            ['en' => 'Saudi Fisheries', 'ar' => 'الأسماك السعودية'],
            ['en' => 'Herfy Food', 'ar' => 'هرفي الغذائية'],

            // =========================
            // Electronics & Technology
            // =========================
            ['en' => 'STC Solutions', 'ar' => 'حلول الاتصالات السعودية'],
            ['en' => 'Mobily Tech', 'ar' => 'موبايلي التقنية'],
            ['en' => 'Elm', 'ar' => 'علم'],
            ['en' => 'Sahara Net', 'ar' => 'صحارى نت'],
            ['en' => 'Advanced Electronics', 'ar' => 'الإلكترونيات المتقدمة'],

            // ============
            // B2B Products
            // ============
            ['en' => 'Saudi Business Machines', 'ar' => 'آلات الأعمال السعودية'],
            ['en' => 'Zain Business', 'ar' => 'زين للأعمال'],
            ['en' => 'Gulf Business Solutions', 'ar' => 'حلول الخليج للأعمال'],
            ['en' => 'Ariba Trade', 'ar' => 'أريبا للتجارة'],
            ['en' => 'Rawafed B2B', 'ar' => 'روافد للأعمال'],

            // ===========================
            // Saudi Agricultural Products
            // ===========================
            ['en' => 'Nadec', 'ar' => 'نادك'],
            ['en' => 'Al Jouf Agricultural', 'ar' => 'الجوف الزراعية'],
            ['en' => 'Watania Agriculture', 'ar' => 'الوطنية الزراعية'],
            ['en' => 'Tabuk Agriculture', 'ar' => 'تبوك الزراعية'],
            ['en' => 'Rafha Farms', 'ar' => 'مزارع رفحاء'],

            // =====================
            // Creative Local Goods
            // =====================
            ['en' => 'Made in KSA', 'ar' => 'صنع في السعودية'],
            ['en' => 'Saudi Artisans', 'ar' => 'الحرفيون السعوديون'],
            ['en' => 'Local Touch', 'ar' => 'لمسة محلية'],
            ['en' => 'Vision Crafts', 'ar' => 'رؤية للحرف'],
            ['en' => 'Creative Najd', 'ar' => 'إبداع نجد'],
        ];

        foreach ($brands as $brand) {

            $brandId = DB::table('brands')->insertGetId([
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('brand_translations')->insert([
                [
                    'brand_id' => $brandId,
                    'locale'   => 'en',
                    'name'     => $brand['en'],
                ],
                [
                    'brand_id' => $brandId,
                    'locale'   => 'ar',
                    'name'     => $brand['ar'],
                ],
            ]);
        }
    }
}
