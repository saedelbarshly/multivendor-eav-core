<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('commercial_register_number')->nullable();
            $table->string('iban')->nullable();
            $table->string('delivery_type')->nullable();
            $table->string('billing_type')->nullable();
            $table->decimal('billing_value', 10, 2)->nullable()->comment('Percentage or subscription amount');
            $table->boolean('can_change_categories')->default(false)->comment('Whether vendor can change main categories');
            $table->integer('stock_alert_threshold')->nullable();
            $table->integer('expiry_alert_before_days')->nullable();
            $table->timestamps();
        });

        Schema::create('merchant_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->string('locale')->index();
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->unique(['merchant_id', 'locale']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('merchant_translations');
        Schema::dropIfExists('merchants');
    }
};
