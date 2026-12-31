<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_transactions', function (Blueprint $table) {
            // The payment that repaid this order. Null while the client still owes it.
            $table->foreignId('payment_id')->nullable()->after('reversed_by')->constrained('payments')->nullOnDelete();
        });

        // Credits were created as pending, and no order could use them
        DB::table('client_credits')->where('status', 'pending')->update(['status' => 'active']);
    }

    public function down(): void
    {
        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_id');
        });
    }
};
