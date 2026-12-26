<?php

use App\Enums\OrderStatus;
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
        Schema::create('order_groups', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('client_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();

            $table->string('delivery_method')->nullable();
            $table->text('route')->nullable();
            $table->string('status')->default(OrderStatus::PENDING);
            $table->longText('status_times')->nullable();
            $table->string('cancel_by')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->boolean('re_order')->default(false);
            $table->text('client_data')->nullable();
            $table->text('driver_data')->nullable();
            $table->text('location_data')->nullable();
            $table->string('phone_code')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });


        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string( 'number')->unique();

            $table->foreignId('order_group_id')->constrained('order_groups')->cascadeOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();

            $table->string('status')->default(OrderStatus::PENDING);
            $table->longText( 'status_times')->nullable();

            $table->decimal('sub_total', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('shipping_cost', 10, 2)->default(0);
            $table->decimal('vat', 10, 2)->default(0);
            $table->decimal('commission', 10, 2)->default(0);
            $table->decimal('vendor_payout', 12, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->string('cancel_by')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->text('vendor_data')->nullable();
            $table->text('location_data')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['order_group_id', 'vendor_id']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('variants')->nullOnDelete();
            $table->foreignId('price_id')->nullable()->constrained('prices')->nullOnDelete();
            $table->foreignId('offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->foreignId('inventory_id')->nullable()->constrained('inventories')->nullOnDelete();

            $table->integer('quantity')->default(0);
            $table->decimal('actual_price', 10, 2);     // base price
            $table->decimal('unit_price', 10, 2);       // after product discount
            $table->decimal('offer_discount', 10, 2)->default(0);
            $table->decimal('coupon_discount', 10, 2)->default(0);
            $table->decimal('vat', 10, 2)->default(0);
            $table->decimal('commission', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->text('product_data')->nullable();
            $table->text('variant_data')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('order_groups');
    }
};
