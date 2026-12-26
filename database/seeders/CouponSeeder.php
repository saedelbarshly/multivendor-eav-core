<?php

namespace Database\Seeders;

use App\Enums\CouponApplyOn;
use App\Enums\CouponType;
use App\Enums\UserType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Database\Seeder;

class CouponSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get first vendor, category, and brand for testing
        $vendor = User::where('user_type', UserType::VENDOR)->first();

        $category = Category::first();
        $brand = Brand::first();

        // 1. GENERAL COUPONS (3 coupons: percentage + fixed + free shipping)
        $this->createGeneralCoupons();

        // 2. VENDOR-SPECIFIC COUPONS (2 coupons: 1 percentage + 1 fixed)
        if ($vendor) {
            $this->createVendorCoupons($vendor);
        }

        // 3. CATEGORY-SPECIFIC COUPONS (2 coupons: 1 percentage + 1 fixed)
        if ($category) {
            $this->createCategoryCoupons($category);
        }

        // 4. BRAND-SPECIFIC COUPONS (2 coupons: 1 percentage + 1 fixed)
        if ($brand) {
            $this->createBrandCoupons($brand);
        }

        // 5. FIRST ORDER COUPONS (2 coupons: 1 percentage + 1 fixed)
        $this->createFirstOrderCoupons();

        $this->command->info('✅ Coupon seeder completed successfully!');
        $this->command->info('📊 Total coupons created: 11');
    }

    /**
     * Create general coupons
     */
    private function createGeneralCoupons(): void
    {
        // Percentage coupon
        $coupon = Coupon::create([
            'code' => 'SAVE10',
            'type' => CouponType::PERCENTAGE,
            'value' => 10,
            'apply_on' => CouponApplyOn::GENERAL,
            'applicable_id' => null,
            'applicable_type' => null,
            'start_at' => now(),
            'end_at' => now()->addMonths(3),
            'min_order_total' => 0,
            'max_order_total' => 0,
            'limit' => 100,
            'limit_for_user' => 1,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $this->createTranslations($coupon, [
            'en' => [
                'name' => 'Save 10%',
                'description' => 'Get 10% off on all products',
            ],
            'ar' => [
                'name' => 'وفر 10%',
                'description' => 'احصل على خصم 10% على جميع المنتجات',
            ],
        ]);

        // Fixed amount coupon
        $coupon = Coupon::create([
            'code' => 'FLAT50',
            'type' => CouponType::FIXED,
            'value' => 50,
            'apply_on' => CouponApplyOn::GENERAL,
            'applicable_id' => null,
            'applicable_type' => null,
            'start_at' => now(),
            'end_at' => now()->addMonths(2),
            'min_order_total' => 200,
            'max_order_total' => 1000,
            'limit' => 50,
            'limit_for_user' => 2,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $this->createTranslations($coupon, [
            'en' => [
                'name' => 'Flat $50 Off',
                'description' => 'Get $50 off on orders above $200',
            ],
            'ar' => [
                'name' => 'خصم 50 دولار',
                'description' => 'احصل على خصم 50 دولار على الطلبات فوق 200 دولار',
            ],
        ]);

        // Free shipping coupon
        $coupon = Coupon::create([
            'code' => 'FREESHIP',
            'type' => CouponType::FREE_SHIPPING,
            'value' => 0,
            'apply_on' => CouponApplyOn::GENERAL,
            'applicable_id' => null,
            'applicable_type' => null,
            'start_at' => now(),
            'end_at' => now()->addMonth(),
            'min_order_total' => 100,
            'max_order_total' => 0,
            'limit' => 200,
            'limit_for_user' => 3,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $this->createTranslations($coupon, [
            'en' => [
                'name' => 'Free Shipping',
                'description' => 'Free shipping on orders above $100',
            ],
            'ar' => [
                'name' => 'شحن مجاني',
                'description' => 'شحن مجاني على الطلبات فوق 100 دولار',
            ],
        ]);

        $this->command->info('✓ Created 3 general coupons (percentage + fixed + free shipping)');
    }

    /**
     * Create vendor-specific coupons
     */
    private function createVendorCoupons(User $vendor): void
    {
        // Percentage coupon
        $coupon = Coupon::create([
            'code' => 'VENDOR15',
            'type' => CouponType::PERCENTAGE,
            'value' => 15,
            'apply_on' => CouponApplyOn::VENDOR,
            'applicable_id' => $vendor->id,
            'applicable_type' => User::class,
            'start_at' => now(),
            'end_at' => now()->addMonths(2),
            'min_order_total' => 150,
            'max_order_total' => 3000,
            'limit' => 80,
            'limit_for_user' => 4,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $vendorName = $vendor->profile?->store_name ?? 'Vendor';
        $this->createTranslations($coupon, [
            'en' => [
                'name' => "15% Off at {$vendorName}",
                'description' => "Get 15% discount on all products from {$vendorName}. All cart items must be from this vendor.",
            ],
            'ar' => [
                'name' => "خصم 15٪ في {$vendorName}",
                'description' => "احصل على خصم 15٪ على جميع المنتجات من {$vendorName}. يجب أن تكون جميع عناصر السلة من هذا البائع.",
            ],
        ]);

        // Fixed amount coupon
        $coupon = Coupon::create([
            'code' => 'VENDOR30',
            'type' => CouponType::FIXED,
            'value' => 30,
            'apply_on' => CouponApplyOn::VENDOR,
            'applicable_id' => $vendor->id,
            'applicable_type' => User::class,
            'start_at' => now(),
            'end_at' => now()->addMonths(2),
            'min_order_total' => 250,
            'max_order_total' => 3000,
            'limit' => 60,
            'limit_for_user' => 2,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $this->createTranslations($coupon, [
            'en' => [
                'name' => "30 SAR Off at {$vendorName}",
                'description' => "Get 30 SAR off on orders from {$vendorName}. Minimum order 250 SAR.",
            ],
            'ar' => [
                'name' => "خصم 30 ريال في {$vendorName}",
                'description' => "احصل على خصم 30 ريال على الطلبات من {$vendorName}. الحد الأدنى للطلب 250 ريال.",
            ],
        ]);

        $this->command->info("✓ Created 2 vendor coupons for {$vendorName} (1 percentage + 1 fixed)");
    }

    /**
     * Create category-specific coupons
     */
    private function createCategoryCoupons(Category $category): void
    {
        // Percentage coupon
        $coupon = Coupon::create([
            'code' => 'CATEGORY25',
            'type' => CouponType::PERCENTAGE,
            'value' => 25,
            'apply_on' => CouponApplyOn::CATEGORY,
            'applicable_id' => $category->id,
            'applicable_type' => Category::class,
            'start_at' => now(),
            'end_at' => now()->addMonths(1),
            'min_order_total' => 100,
            'max_order_total' => 2000,
            'limit' => 50,
            'limit_for_user' => 3,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $categoryName = $category->name ?? 'Category';
        $this->createTranslations($coupon, [
            'en' => [
                'name' => "25% Off on {$categoryName}",
                'description' => "Get 25% discount on all {$categoryName} products. All cart items must be from this category.",
            ],
            'ar' => [
                'name' => "خصم 25٪ على {$categoryName}",
                'description' => "احصل على خصم 25٪ على جميع منتجات {$categoryName}. يجب أن تكون جميع عناصر السلة من هذه الفئة.",
            ],
        ]);

        // Fixed amount coupon
        $coupon = Coupon::create([
            'code' => 'CATEGORY40',
            'type' => CouponType::FIXED,
            'value' => 40,
            'apply_on' => CouponApplyOn::CATEGORY,
            'applicable_id' => $category->id,
            'applicable_type' => Category::class,
            'start_at' => now(),
            'end_at' => now()->addMonths(1),
            'min_order_total' => 300,
            'max_order_total' => 2000,
            'limit' => 40,
            'limit_for_user' => 2,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $this->createTranslations($coupon, [
            'en' => [
                'name' => "40 SAR Off on {$categoryName}",
                'description' => "Get 40 SAR off on {$categoryName} products. Minimum order 300 SAR.",
            ],
            'ar' => [
                'name' => "خصم 40 ريال على {$categoryName}",
                'description' => "احصل على خصم 40 ريال على منتجات {$categoryName}. الحد الأدنى للطلب 300 ريال.",
            ],
        ]);

        $this->command->info("✓ Created 2 category coupons for {$categoryName} (1 percentage + 1 fixed)");
    }

    /**
     * Create brand-specific coupons
     */
    private function createBrandCoupons(Brand $brand): void
    {
        // Percentage coupon
        $coupon = Coupon::create([
            'code' => 'BRAND30',
            'type' => CouponType::PERCENTAGE,
            'value' => 30,
            'apply_on' => CouponApplyOn::BRAND,
            'applicable_id' => $brand->id,
            'applicable_type' => Brand::class,
            'start_at' => now(),
            'end_at' => now()->addMonths(2),
            'min_order_total' => 200,
            'max_order_total' => 4000,
            'limit' => 70,
            'limit_for_user' => 5,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $brandName = $brand->name ?? 'Brand';
        $this->createTranslations($coupon, [
            'en' => [
                'name' => "30% Off on {$brandName}",
                'description' => "Get 30% off on all {$brandName} products. All cart items must be from this brand.",
            ],
            'ar' => [
                'name' => "خصم 30٪ على {$brandName}",
                'description' => "احصل على خصم 30٪ على جميع منتجات {$brandName}. يجب أن تكون جميع عناصر السلة من هذه العلامة التجارية.",
            ],
        ]);

        // Fixed amount coupon
        $coupon = Coupon::create([
            'code' => 'BRAND60',
            'type' => CouponType::FIXED,
            'value' => 60,
            'apply_on' => CouponApplyOn::BRAND,
            'applicable_id' => $brand->id,
            'applicable_type' => Brand::class,
            'start_at' => now(),
            'end_at' => now()->addMonths(2),
            'min_order_total' => 350,
            'max_order_total' => 4000,
            'limit' => 50,
            'limit_for_user' => 3,
            'is_active' => true,
            'is_first_order' => false,
        ]);

        $this->createTranslations($coupon, [
            'en' => [
                'name' => "60 SAR Off on {$brandName}",
                'description' => "Get 60 SAR off on {$brandName} products. Minimum order 350 SAR.",
            ],
            'ar' => [
                'name' => "خصم 60 ريال على {$brandName}",
                'description' => "احصل على خصم 60 ريال على منتجات {$brandName}. الحد الأدنى للطلب 350 ريال.",
            ],
        ]);

        $this->command->info("✓ Created 2 brand coupons for {$brandName} (1 percentage + 1 fixed)");
    }

    /**
     * Create first order coupons
     */
    private function createFirstOrderCoupons(): void
    {
        // Percentage coupon
        $coupon = Coupon::create([
            'code' => 'WELCOME20',
            'type' => CouponType::PERCENTAGE,
            'value' => 20,
            'apply_on' => CouponApplyOn::FIRST_ORDER,
            'applicable_id' => null,
            'applicable_type' => null,
            'start_at' => now(),
            'end_at' => now()->addMonths(6),
            'min_order_total' => 0,
            'max_order_total' => 0,
            'limit' => 1000,
            'limit_for_user' => 1,
            'is_active' => true,
            'is_first_order' => true,
        ]);

        $this->createTranslations($coupon, [
            'en' => [
                'name' => 'Welcome Offer',
                'description' => '20% off on your first order',
            ],
            'ar' => [
                'name' => 'عرض الترحيب',
                'description' => 'خصم 20% على طلبك الأول',
            ],
        ]);

        $this->command->info('✓ Created 1 first order coupon (percentage)');
    }

    /**
     * Create translations for a coupon
     */
    private function createTranslations(Coupon $coupon, array $translations): void
    {
        foreach ($translations as $locale => $data) {
            $coupon->translateOrNew($locale)->name = $data['name'];
            $coupon->translateOrNew($locale)->description = $data['description'] ?? null;
        }
        $coupon->save();
    }
}
