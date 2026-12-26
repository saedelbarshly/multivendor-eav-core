<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('feature_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feature_id')->constrained()->cascadeOnDelete();
            $table->string('hex_color')->nullable();
            $table->boolean('is_active')->default(1);
            $table->timestamps();
        });

        Schema::create('feature_value_translations', function (Blueprint $table) {
            $table->id();
            $table->string('value');
            $table->string('locale')->nullable();
            $table->foreignId('feature_value_id')->constrained()->cascadeOnDelete();
            $table->unique(['feature_value_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('feature_value_translations');
        Schema::dropIfExists('feature_values');
    }
};
