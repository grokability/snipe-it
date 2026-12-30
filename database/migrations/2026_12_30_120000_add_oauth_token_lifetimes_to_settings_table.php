<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('oauth_access_token_minutes')->nullable();
            $table->unsignedSmallInteger('oauth_refresh_token_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['oauth_access_token_minutes', 'oauth_refresh_token_days']);
        });
    }
};
