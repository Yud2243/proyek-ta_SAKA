<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_website', function (Blueprint $table) {
            $table->string('public_price_mode', 16)->default('inherit');
            $table->decimal('public_price_override', 15, 2)->nullable();
            $table->decimal('public_price_max_override', 15, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_website', function (Blueprint $table) {
            $table->dropColumn(['public_price_mode', 'public_price_override', 'public_price_max_override']);
        });
    }
};
