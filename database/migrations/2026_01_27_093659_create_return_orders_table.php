<?php

use App\Enums\ReturnStatus;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('return_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();

            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();

            $table->string('type')->nullable();
            $table->string('mode')->nullable();
            
            $table->string('status')->default(ReturnStatus::PENDING);
            $table->longText('status_times')->nullable();

            $table->text('vendor_note')->nullable();
            $table->text('admin_note')->nullable();
            $table->boolean('is_admin_approved')->default(false);
            $table->text('client_data')->nullable();
            $table->text('vendor_data')->nullable();
            $table->text('location_data')->nullable();

            $table->timestamps();
        });

        Schema::create('return_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('variants')->nullOnDelete();
            $table->foreignId('inventory_id')->nullable()->constrained('inventories')->nullOnDelete();

            $table->text('reason')->nullable();
            $table->string('status')->nullable();
            $table->string('inventory_type')->nullable();
            $table->string('shipping_cost_by')->nullable();
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->decimal('total_price', 10, 2)->default(0);
            $table->decimal('vat', 10, 2)->default(0);
            $table->decimal('commission', 10, 2)->default(0);
            $table->decimal('shipping_cost', 10, 2)->default(0);
            
            $table->foreignId('exchange_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('exchange_variant_id')->nullable()->constrained('variants')->nullOnDelete();
            
            $table->decimal('exchange_unit_price', 10, 2)->default(0);
            $table->decimal('exchange_vat', 10, 2)->default(0);
            $table->decimal('exchange_commission', 10, 2)->default(0);
            $table->decimal('exchange_total', 10, 2)->default(0); // total + vat

            $table->decimal('price_difference', 10, 2)->default(0); // For exchange: new_price - old_price (+ customer pays, - customer gets refund)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('return_order_items');
        Schema::dropIfExists('return_orders');
    }
};
