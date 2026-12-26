<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_fields', function (Blueprint $table) {
            $table->boolean('action_enabled')->default(false);
            $table->string('action_label')->nullable();
            $table->text('action_url_template')->nullable();
            $table->boolean('action_new_tab')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('custom_fields', function (Blueprint $table) {
            $table->dropColumn([
                'action_enabled',
                'action_label',
                'action_url_template',
                'action_new_tab',
            ]);
        });
    }
};
