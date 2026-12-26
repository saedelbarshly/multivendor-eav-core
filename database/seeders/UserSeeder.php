<?php

namespace Database\Seeders;

use App\Models\Bank;
use App\Models\City;
use App\Models\User;
use App\Models\Driver;
use App\Models\Country;
use App\Models\Merchant;
use App\Enums\UserType;
use App\Models\Category;
use App\Models\Location;
use App\Enums\BillingType;
use App\Models\MerchantCity;
use App\Enums\DeliveryType;
use Illuminate\Database\Seeder;
use App\Models\MerchantTranslation;
use App\Enums\BankVerificationStatus;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create Admin
        User::create([
            'name'                 => 'Admin',
            'email'                => 'admin@gmail.com',
            'phone_code'           => '966',
            'phone'                => '555555555',
            'password'             => '123456789',
            'user_type'            => UserType::ADMIN,
            'is_active'            => true,
            'is_super'             => true,
            'email_verified_at'    => now(),
            'phone_verified_at'    => now(),
        ]);

        // // Get Saudi Arabia country and cities
        $country = Country::where('code', 'SA')->first();
        $cities = City::where('country_id', $country->id)->limit(3)->get();
        
        // Get main categories (level 1) - ensure we have categories
        $categories = Category::where('level', 1)->where('is_active', true)->get();
        
        if ($categories->isEmpty()) {
            throw new \Exception('No active main categories found. Please seed categories first.');
        }

        // Create 3 Vendors
        for ($i = 1; $i <= 3; $i++) {
            $vendor = User::create([
                'name'                 => "Vendor $i",
                'email'                => "vendor$i@gmail.com",
                'username'             => "vendor$i", 
                'phone_code'           => '966',
                'phone'                => '50000000' . $i,
                'password'             => '123456789',
                'user_type'            => UserType::VENDOR,
                'is_active'            => true,
                'email_verified_at'    => now(),
                'phone_verified_at'    => now(),
            ]);

            // Determine delivery type (alternate between platform and merchant)
            $deliveryType = $i % 2 == 0 ? DeliveryType::PLATFORM : DeliveryType::MERCHANT;
            
            // Determine billing type (alternate between commission and subscription)
            $billingType = $i % 2 == 0 ? BillingType::COMMISSION : BillingType::SUBSCRIPTION;
            $billingValue = $billingType === BillingType::COMMISSION ? 10.00 : 500.00; // 10% or 500 SAR

            // Create Merchant
            $merchant = Merchant::create([
                'user_id'                      => $vendor->id,
                'commercial_register_number'   => 'CR' . str_pad($i, 10, '0', STR_PAD_LEFT),
                'iban'                         => 'SA' . str_pad($i, 22, '0', STR_PAD_LEFT),
                'delivery_type'                => $deliveryType,
                'billing_type'                 => $billingType,
                'billing_value'                => $billingValue,
                'can_change_categories'        => $i === 1, // Only first vendor can change categories
            ]);

            // Create Merchant Translations
            MerchantTranslation::create([
                'merchant_id' => $merchant->id,
                'locale'      => 'ar',
                'name'        => "متجر $i",
                'description' => "وصف المتجر $i",
            ]);

            MerchantTranslation::create([
                'merchant_id' => $merchant->id,
                'locale'      => 'en',
                'name'        => "Store $i",
                'description' => "Description for Store $i",
            ]);

            // Create Location for vendor
            if ($cities->isNotEmpty()) {
                $city = $cities->random();
                Location::create([
                    'user_id'         => $vendor->id,
                    'country_id'      => $country->id,
                    'city_id'         => $city->id,
                    'name'            => "Store Location $i",
                    'property_number' => 'Building ' . rand(1, 100),
                    'details'         => "Main store location for Vendor $i",
                    'lat'             => 24.7136 + (rand(-100, 100) / 1000), // Riyadh area
                    'lng'             => 46.6753 + (rand(-100, 100) / 1000),
                    'is_default'      => true,
                ]);
            }

            // Create Bank account for vendor
            Bank::create([
                'user_id'             => $vendor->id,
                'bank_name'           => $i % 2 == 0 ? 'Al Rajhi Bank' : 'Saudi National Bank',
                'account_holder_name' => "Vendor $i",
                'iban'                => 'SA' . str_pad($i * 100, 22, '0', STR_PAD_LEFT),
                'is_default'          => true,
                'verification_status' => BankVerificationStatus::VERIFIED,
            ]);

            // Assign categories to merchant (specialties) - ALL vendors must have categories
            // Attach 1-2 random categories to the vendor's specialties
            $numCategories = min(rand(1, 2), $categories->count());
            $vendorCategories = $categories->random($numCategories);
            $vendor->specialties()->attach($vendorCategories->pluck('id'));
            
            // Also attach to merchant_categories table
            $merchant->categories()->attach($vendorCategories->pluck('id'));

            // If delivery type is MERCHANT, add merchant cities (merchant handles delivery)
            // If delivery type is PLATFORM, do NOT add cities (platform handles delivery)
            if ($deliveryType === DeliveryType::MERCHANT && $cities->isNotEmpty()) {
                foreach ($cities as $city) {
                    MerchantCity::create([
                        'user_id'        => $vendor->id,
                        'country_id'     => $country->id,
                        'city_id'        => $city->id,
                        'delivery_price' => rand(10, 50),
                    ]);
                }
            }
        }

        // Create 3 Drivers
        for ($i = 1; $i <= 3; $i++) {
            $driver = User::create([
                'name'                 => "Driver $i",
                'email'                => "driver$i@gmail.com",
                'phone_code'           => '966',
                'phone'                => '51000000' . $i,
                'password'             => '123456789',
                'user_type'            => UserType::DRIVER,
                'is_active'            => true,
                'email_verified_at'    => now(),
                'phone_verified_at'    => now(),
            ]);

            // Create Driver
            Driver::create([
                'user_id'      => $driver->id,
                'plate_number' => 'ABC-' . str_pad($i, 4, '0', STR_PAD_LEFT),
                'iban'         => 'SA' . str_pad($i + 100, 22, '0', STR_PAD_LEFT),
            ]);
        }
    }
}
