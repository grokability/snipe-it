<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        if (! $this->oauthClientsIdIsStillInteger()) {
            return;
        }

        $original = require __DIR__.'/2026_11_10_164924_migrate_oauth_clients_to_uuid_primary_keys.php';
        $original->up();
    }

    public function down(): void
    {
        //
    }

    /**
     * True when oauth_clients.id is still a pre-conversion integer
     * type (bigint on the broken mariadb installs).
     */
    private function oauthClientsIdIsStillInteger(): bool
    {
        $prefix = DB::getTablePrefix();
        $tableName = $prefix.'oauth_clients';

        $row = DB::selectOne(
            'SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS'
            .' WHERE TABLE_SCHEMA = DATABASE()'
            .' AND TABLE_NAME = ?'
            .' AND COLUMN_NAME = ?',
            [$tableName, 'id']
        );

        if ($row === null) {
            return false;
        }

        $dataType = strtolower((string) ($row->DATA_TYPE ?? $row->data_type ?? ''));

        return in_array($dataType, ['bigint', 'int', 'integer', 'mediumint', 'smallint', 'tinyint'], true);
    }
};
