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
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('tag_color')->after('name')->nullable()->default(null);
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->string('tag_color')->after('name')->nullable()->default(null);
        });

        Schema::table('manufacturers', function (Blueprint $table): void {
            $table->string('tag_color')->after('name')->nullable()->default(null);
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->string('tag_color')->after('name')->nullable()->default(null);
        });

        Schema::table('locations', function (Blueprint $table): void {
            $table->string('tag_color')->after('name')->nullable()->default(null);
        });

        Schema::table('departments', function (Blueprint $table): void {
            $table->string('tag_color')->after('name')->nullable()->default(null);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('companies', function ($table): void {
            $table->dropColumn('tag_color');
        });

        Schema::table('categories', function ($table): void {
            $table->dropColumn('tag_color');
        });

        Schema::table('manufacturers', function ($table): void {
            $table->dropColumn('tag_color');
        });

        Schema::table('suppliers', function ($table): void {
            $table->dropColumn('tag_color');
        });

        Schema::table('locations', function ($table): void {
            $table->dropColumn('tag_color');
        });

        Schema::table('departments', function ($table): void {
            $table->dropColumn('tag_color');
        });
    }
};
