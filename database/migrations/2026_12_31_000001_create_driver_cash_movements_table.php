<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The cash that a driver takes from clients and hands over to the company. The
 * balance is the sum of the rows and is not stored anywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('order_group_id')->nullable()->constrained('order_groups')->nullOnDelete();
            $table->string('type'); // collected, handed_over
            $table->decimal('amount', 15, 2);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();

            // The cash of an order is collected once
            $table->unique(['order_group_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_cash_movements');
    }
};
