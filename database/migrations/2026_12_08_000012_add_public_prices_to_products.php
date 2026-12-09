<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('public_price', 15, 2)->nullable()->after('price');
            $table->decimal('public_price_max', 15, 2)->nullable()->after('price_max');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['public_price', 'public_price_max']);
        });
    }
};
