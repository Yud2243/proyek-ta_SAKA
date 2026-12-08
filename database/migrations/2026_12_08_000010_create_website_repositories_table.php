<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_repositories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('owner', 100);
            $table->string('repository', 100);
            $table->string('branch', 191);
            $table->string('product_directory');
            $table->string('article_directory');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_repositories');
    }
};
