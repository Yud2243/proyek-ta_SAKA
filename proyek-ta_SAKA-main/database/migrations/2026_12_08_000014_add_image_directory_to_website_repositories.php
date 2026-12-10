<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_repositories', function (Blueprint $table) {
            $table->string('image_directory')->default('images');
        });
    }

    public function down(): void
    {
        Schema::table('website_repositories', function (Blueprint $table) {
            $table->dropColumn('image_directory');
        });
    }
};
