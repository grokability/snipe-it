<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Clean up assets that got partially unassigned by earlier versions
     * of the API / MCP delete paths, which cleared `assigned_to` but
     * left `assigned_type` populated.
     */
    public function up(): void
    {
        DB::table('assets')
            ->whereNull('assigned_to')
            ->whereNotNull('assigned_type')
            ->update(['assigned_type' => null]);
    }

    public function down(): void
    {
        // No-op. The pre-migration state is a data-integrity bug the
        // Asset model's validation rules already refused to let any
        // save re-produce, so there is nothing to restore.
    }
};
