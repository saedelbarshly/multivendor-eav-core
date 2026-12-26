<?php

namespace Database\Seeders;

use App\Enums\InventoryType;
use App\Enums\ProductType;
use App\Enums\UnitType;
use App\Enums\UserType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Feature;
use App\Models\FeatureValue;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Offer;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductTranslation;
use App\Models\User;
use App\Models\Variant;
use App\Models\VariantFeature;
use Illuminate\Database\Seeder;
use Modules\Media\Models\Media;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get vendors
        $vendors = User::where('user_type', UserType::VENDOR)->get();
        
        if ($vendors->isEmpty()) {
            $this->command->error('No vendors found. Please run UserSeeder first.');
            return;
        }

        // Get brands
        $brands = Brand::where('is_active', true)->get();
        if ($brands->isEmpty()) {
            $this->command->error('No brands found. Please run BrandSeeder first.');
            return;
        }

        // Get categories (level 1 and 2)
        $mainCategories = Category::where('level', 1)->where('is_active', true)->get();
        if ($mainCategories->isEmpty()) {
            $this->command->error('No main categories found. Please run CategorySeeder first.');
            return;
        }

        // Get features for variant products
        $features = Feature::with('featureValues')->get();

        $this->command->info('Starting to seed products...');

        // Create 20 products (mix of simple and variant)
        for ($i = 1; $i <= 20; $i++) {
            $vendor = $vendors->random();
            $brand = $brands->random();
            $mainCategory = $mainCategories->random();
            
            // Get subcategories for the selected main category
            $subCategories = Category::where('parent_id', $mainCategory->id)
                ->where('level', 2)
                ->where('is_active', true)
                ->get();
            
            if ($subCategories->isEmpty()) {
                $this->command->warn("No subcategories found for category {$mainCategory->id}. Skipping product $i.");
                continue;
            }
            
            $subCategory = $subCategories->random();

            // Alternate between simple and variant products
            $productType = $i % 3 == 0 ? ProductType::VARIANT : ProductType::SIMPLE;
            
            $unitTypes = [UnitType::PIECE, UnitType::KG, UnitType::METER, UnitType::PACKET];
            $unitType = $unitTypes[array_rand($unitTypes)];

            // Create product
            $product = Product::create([
                'user_id' => $vendor->id,
                'brand_id' => $brand->id,
                'category_id' => $mainCategory->id,
                'sub_category_id' => $subCategory->id,
                'product_type' => $productType,
                'unit_type' => $unitType,
                'sku' => 'SKU-' . str_pad($i, 6, '0', STR_PAD_LEFT),
                'barcode' => 'BAR-' . str_pad($i, 10, '0', STR_PAD_LEFT),
                'is_returnable' => (bool) rand(0, 1),
                'is_exchangeable' => (bool) rand(0, 1),
                'is_recommended' => (bool) rand(0, 1),
                'is_active' => true,
            ]);

            // Create translations
            ProductTranslation::create([
                'product_id' => $product->id,
                'locale' => 'en',
                'name' => "Product $i - " . $brand->name,
                'description' => "This is a detailed description for Product $i. It includes all the features and benefits of this amazing product from {$brand->name}.",
            ]);

            ProductTranslation::create([
                'product_id' => $product->id,
                'locale' => 'ar',
                'name' => "منتج $i - " . $brand->name,
                'description' => "هذا وصف تفصيلي للمنتج رقم $i. يتضمن جميع الميزات والفوائد لهذا المنتج الرائع من {$brand->name}.",
            ]);

            // Create dummy media entries (you can replace with actual image uploads)
            $mainMedia = $this->createDummyMedia($product, 'main', $i);

            // Create gallery images for simple products
            if ($productType === ProductType::SIMPLE) {
                for ($g = 1; $g <= 3; $g++) {
                    $this->createDummyMedia($product, 'gallery', $i, $g);
                }
            }

            if ($productType === ProductType::SIMPLE) {
                // Create price for simple product
                $basePrice = rand(50, 500);
                Price::create([
                    'model_type' => Product::class,
                    'model_id' => $product->id,
                    'price' => $basePrice,
                    'is_active' => true,
                ]);

                // Create inventory
                $inventory = Inventory::create([
                    'model_type' => Product::class,
                    'model_id' => $product->id,
                    'batch_number' => 'BATCH-' . str_pad($i, 6, '0', STR_PAD_LEFT),
                    'expiry_date' => rand(0, 1) ? now()->addMonths(rand(6, 24)) : null,
                ]);

                // Create inventory movement (initial stock)
                $initialQuantity = rand(50, 200);
                InventoryMovement::create([
                    'model_type' => Product::class,
                    'model_id' => $product->id,
                    'inventory_id' => $inventory->id,
                    'type' => InventoryType::IN,
                    'quantity' => $initialQuantity,
                    'note' => 'Initial stock',
                ]);

                // 50% chance to create an offer
                if (rand(0, 1)) {
                    Offer::create([
                        'model_type' => Product::class,
                        'model_id' => $product->id,
                        'discount' => rand(10, 50),
                        'start_at' => now(),
                        'end_at' => now()->addDays(rand(7, 30)),
                        'quantity' => rand(10, 50),
                        'is_active' => true,
                    ]);
                }

                $this->command->info("Created SIMPLE product: {$product->id} - Product $i");
            } else {
                // Create VARIANT product with variants
                if ($features->isEmpty()) {
                    $this->command->warn("No features found for variant products. Skipping variants for product $i.");
                    continue;
                }

                // Create 2-3 variants
                $numVariants = rand(2, 3);
                $usedFeatureCombinations = [];

                for ($v = 1; $v <= $numVariants; $v++) {
                    // Select random features for this variant
                    $selectedFeatures = $features->random(min(2, $features->count()));
                    
                    // Create unique feature combination
                    $featureCombination = [];
                    foreach ($selectedFeatures as $feature) {
                        if ($feature->featureValues->isEmpty()) {
                            continue;
                        }
                        $featureValue = $feature->featureValues->random();
                        $featureCombination[$feature->id] = $featureValue->id;
                    }

                    // Check if combination already used
                    $combinationKey = json_encode($featureCombination);
                    if (in_array($combinationKey, $usedFeatureCombinations)) {
                        continue;
                    }
                    $usedFeatureCombinations[] = $combinationKey;

                    // Create variant
                    $variant = Variant::create([
                        'product_id' => $product->id,
                        'sku' => 'SKU-' . str_pad($i, 6, '0', STR_PAD_LEFT) . '-V' . $v,
                        'barcode' => 'BAR-' . str_pad($i, 10, '0', STR_PAD_LEFT) . '-V' . $v,
                        'is_active' => true,
                    ]);

                    // Create variant media
                    for ($g = 1; $g <= 3; $g++) {
                        $this->createDummyMedia($variant, 'variant_gallery', $i, $g, $v);
                    }

                    // Create variant features
                    foreach ($featureCombination as $featureId => $featureValueId) {
                        VariantFeature::create([
                            'variant_id' => $variant->id,
                            'feature_id' => $featureId,
                            'feature_value_id' => $featureValueId,
                        ]);
                    }

                    // Create price for variant
                    $variantPrice = rand(50, 500);
                    Price::create([
                        'model_type' => Variant::class,
                        'model_id' => $variant->id,
                        'price' => $variantPrice,
                        'is_active' => true,
                    ]);

                    // Create inventory for variant
                    $variantInventory = Inventory::create([
                        'model_type' => Variant::class,
                        'model_id' => $variant->id,
                        'batch_number' => 'BATCH-' . str_pad($i, 6, '0', STR_PAD_LEFT) . '-V' . $v,
                        'expiry_date' => rand(0, 1) ? now()->addMonths(rand(6, 24)) : null,
                    ]);

                    // Create inventory movement for variant
                    $variantQuantity = rand(30, 150);
                    InventoryMovement::create([
                        'model_type' => Variant::class,
                        'model_id' => $variant->id,
                        'inventory_id' => $variantInventory->id,
                        'type' => InventoryType::IN,
                        'quantity' => $variantQuantity,
                        'note' => 'Initial stock for variant',
                    ]);

                    // 40% chance to create an offer for variant
                    if (rand(0, 10) < 4) {
                        Offer::create([
                            'model_type' => Variant::class,
                            'model_id' => $variant->id,
                            'discount' => rand(10, 40),
                            'start_at' => now(),
                            'end_at' => now()->addDays(rand(7, 30)),
                            'quantity' => rand(10, 30),
                            'is_active' => true,
                        ]);
                    }
                }

                $this->command->info("Created VARIANT product: {$product->id} - Product $i with $numVariants variants");
            }
        }

        $this->command->info('Product seeding completed successfully!');
    }

    /**
     * Create a dummy media entry
     */
    private function createDummyMedia($model, string $option, int $productNum, int $galleryNum = 1, int $variantNum = null): Media
    {
        $modelType = get_class($model);
        $modelId = $model->id;
        
        // Generate a unique ID for media
        $mediaId = uniqid('media_', true);
        
        // Create dummy image path
        $fileName = $variantNum 
            ? "product_{$productNum}_variant_{$variantNum}_{$option}_{$galleryNum}.jpg"
            : "product_{$productNum}_{$option}_{$galleryNum}.jpg";
        
        return Media::create([
            'id' => $mediaId,
            'model_type' => $modelType,
            'model_id' => $modelId,
            'name' => $fileName,
            'type' => 'image',
            'extension' => 'jpg',
            'path' => "products/{$fileName}",
            'disk' => 'public',
            'size' => rand(50000, 500000),
            'width' => '800',
            'height' => '800',
            'option' => $option,
            'is_attached' => true,
            'metadata' => json_encode([
                'width' => 800,
                'height' => 800,
            ]),
        ]);
    }
}
