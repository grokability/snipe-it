<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $original = require __DIR__.'/2026_11_10_164924_migrate_oauth_clients_to_uuid_primary_keys.php';
        $original->up();
    }

    public function down(): void
    {
        
    }
};
