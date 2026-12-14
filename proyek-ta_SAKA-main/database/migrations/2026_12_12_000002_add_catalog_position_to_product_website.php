<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_website', function (Blueprint $table) {
            $table->unsignedInteger('catalog_position')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_website', function (Blueprint $table) {
            $table->dropColumn('catalog_position');
        });
    }
};
