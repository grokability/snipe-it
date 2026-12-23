<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('custom_fields', function (Blueprint $table): void {
            $table->boolean('display_checkin')->default(0);
            $table->boolean('display_checkout')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('custom_fields', function (Blueprint $table): void {
            $table->dropColumn('display_checkin');
            $table->dropColumn('display_checkout');
        });
    }
};
