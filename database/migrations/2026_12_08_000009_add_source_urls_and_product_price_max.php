<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('source_url')->nullable()->unique();
            $table->decimal('price_max', 15, 2)->nullable();
        });
        Schema::table('articles', function (Blueprint $table) {
            $table->string('source_url')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropUnique(['source_url']);
            $table->dropColumn('source_url');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['source_url']);
            $table->dropColumn(['source_url', 'price_max']);
        });
    }
};
