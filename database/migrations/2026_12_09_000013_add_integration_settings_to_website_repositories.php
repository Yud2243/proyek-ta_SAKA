<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_repositories', function (Blueprint $table) {
            $table->json('catalog_mapping')->nullable();
            $table->string('url_pattern')->nullable();
            $table->string('adapter', 32)->default('auto');
            $table->string('image_directory')->nullable();
            $table->string('content_format', 32)->nullable();
            $table->string('deployment_provider', 32)->default('none');
            $table->string('connection_status', 32)->default('unchecked');
            $table->timestamp('connection_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('website_repositories', function (Blueprint $table) {
            $table->dropColumn([
                'catalog_mapping', 'url_pattern', 'adapter', 'image_directory', 'content_format',
                'deployment_provider', 'connection_status', 'connection_checked_at',
            ]);
        });
    }
};
