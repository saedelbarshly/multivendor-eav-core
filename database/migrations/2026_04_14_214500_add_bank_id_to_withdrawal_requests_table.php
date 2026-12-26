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
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            // Add bank_id column after user_id
            $table->foreignId('bank_id')
                ->nullable()
                ->after('user_id')
                ->constrained('banks')
                ->nullOnDelete();
            
            // Make iban nullable since it can come from bank
            $table->string('iban')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            // Drop foreign key and column
            $table->dropForeign(['bank_id']);
            $table->dropColumn('bank_id');
            
            // Make iban required again
            $table->string('iban')->nullable(false)->change();
        });
    }
};
