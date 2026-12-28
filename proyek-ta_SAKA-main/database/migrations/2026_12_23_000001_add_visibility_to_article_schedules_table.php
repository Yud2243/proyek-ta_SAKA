<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_schedules', function (Blueprint $table) {
            $table->boolean('hide_until_publish')->default(false);
            $table->timestamp('hide_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('article_schedules', function (Blueprint $table) {
            $table->dropColumn(['hide_until_publish', 'hide_requested_at']);
        });
    }
};
