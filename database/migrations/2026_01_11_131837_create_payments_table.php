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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid();

            $table->string('status')->default('pending');
            $table->string('payment_status')->default('not_paid');
            $table->string('payment_method')->nullable();
            $table->string('transaction_code')->nullable();
            $table->string('transaction_type')->nullable();

             // price info
            $table->decimal('paid_amount', 40)->default(0); // total paid amount
            $table->decimal('total', 40)->default(0); // total amount
            $table->decimal('subtotal', 40)->default(0); // subtotal amount
            $table->decimal('vendor_gross', 40)->default(0); // vendors gross amount
            $table->decimal('vendor_payout', 40)->default(0); // vendors payout amount

            $table->decimal('cash_payment_fees', 40)->default(0); // cash payment fees
            $table->decimal('cash_fees_percentage', 40)->default(0); // cash fees percentage

            $table->decimal('commission_amount', 40)->default(0); // commission amount
            $table->decimal('commission_percentage', 40)->default(0); // commission percentage

            $table->decimal('vat', 40)->default(0); // vat amount
            $table->decimal('vat_amount', 40)->default(0); // vat amount

            $table->decimal('discount', 40)->default(0); // discount amount
            $table->decimal('discount_percentage', 40)->default(0); // discount percentage
            $table->string('discount_paid_by')->nullable();

            $table->decimal('shipping_cost', 40)->default(0); // shipping cost
            $table->decimal('refund_amount', 40)->default(0); // refund amount
            $table->decimal('collect_amount', 40)->default(0); // collect amount

            $table->string('currency')->nullable();
            $table->string('type')->nullable();
            $table->json('metadata')->nullable();
            $table->nullableMorphs('payable');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
