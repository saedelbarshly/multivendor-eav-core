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
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_credit_id')->constrained('client_credits')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('deferred_invoice_id')->nullable()->constrained('deferred_invoices')->nullOnDelete();
            $table->nullableMorphs('transactionable', 'credit_trans_morph_index');
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('credit_before', 15, 2)->default(0);
            $table->decimal('credit_after', 15, 2)->default(0);
            $table->string('type'); // debit, credit, adjustment, refund
            $table->string('status')->default('completed'); // pending, completed, failed, reversed
            $table->text('description')->nullable();
            $table->string('reference')->nullable()->unique();
            $table->foreignId('reversed_by')->nullable()->constrained('credit_transactions')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
    }
};
