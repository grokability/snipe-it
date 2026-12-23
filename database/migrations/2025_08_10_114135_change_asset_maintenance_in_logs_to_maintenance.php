<?php

use App\Models\Actionlog;
use App\Models\Maintenance;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Actionlog::where('item_type', 'App\\Models\\AssetMaintenance')->update(['item_type' => Maintenance::class]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {}
};
