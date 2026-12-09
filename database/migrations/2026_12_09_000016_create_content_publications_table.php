<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('owner', 100);
            $table->string('repository', 100);
            $table->string('branch', 191);
            $table->string('kind', 32);
            $table->string('path', 500);
            $table->string('file_sha', 64)->nullable();
            $table->string('commit_sha', 64)->nullable();
            $table->string('merge_sha', 64)->nullable();
            $table->unsignedBigInteger('pull_request_number')->nullable();
            $table->string('publication_status', 32);
            $table->string('live_status', 32)->default('unverified');
            $table->string('live_url', 500)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->index(['website_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_publications');
    }
};
