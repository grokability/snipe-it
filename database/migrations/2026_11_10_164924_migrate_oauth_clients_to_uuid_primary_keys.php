<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Passport v13's Client model uses the HasUuids trait so client IDs are
 * generated as UUIDs on save. The v12 schema stores oauth_clients.id
 * (and the client_id FKs on oauth_access_tokens, oauth_auth_codes,
 * oauth_personal_access_clients) as bigint auto-increment. INSERTs from
 * Passport v13 fail with a duplicate-key collision because the UUID
 * string truncates into the bigint column.
 *
 * This migration swaps those four id/FK columns from bigint to char(36)
 * and backfills existing clients with freshly minted UUIDs. Other v12
 * columns (user_id, redirect, personal_access_client, password_client)
 * stay as-is. Passport v13's ClientRepository::create() is column-list-
 * aware and falls back to those shapes when redirect_uris and
 * grant_types do not exist.
 *
 * Driver gating: MariaDB/MySQL uses the in-place CHANGE/MODIFY flow
 * below to preserve data on live installs. SQLite can't ALTER COLUMN
 * TYPE in-place, and its `INTEGER PRIMARY KEY` is a strict rowid
 * alias that rejects UUID strings, so the SQLite path does a
 * drop-and-recreate on the four tables. That is safe because SQLite
 * is only used by the test suite (fresh DB per run) and not for
 * production Snipe-IT installs. Postgres isn't officially supported
 * by Passport's Snipe-IT fork but is covered by a drop-and-recreate
 * path for symmetry with SQLite.
 *
 * Idempotency: MySQL DDL is not transactional, so a prior partial run
 * can leave shadow columns in place. Every Schema add is guarded by a
 * hasColumn check so a retry after a failure converges cleanly.
 *
 * Orphans: dependent rows (tokens, auth codes, personal-access-client
 * rows) whose client_id has no matching oauth_clients.id row cannot be
 * backfilled with a UUID and would fail the final NOT NULL constraint.
 * Those rows are already functionally dead so they are pruned before
 * the rename.
 *
 * Table prefixes: raw ALTER statements are routed through
 * DB::getTablePrefix() so sites running Snipe-IT with DB_PREFIX set
 * target the correct physical table name.
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite' || $driver === 'pgsql') {
            $this->upSqliteOrPostgres();
            $this->hashLegacyClientSecrets();

            return;
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        $prefix = DB::getTablePrefix();

        // If `id` is already a string type, a prior (possibly partial)
        // migration already did the bigint->uuid conversion. The body below
        // assumes bigint source values and would (a) cast every
        // existing UUID through `(int) $oldId` to 0, collapsing the
        // idMap into a single [0 => latest-uuid] entry that stamps
        // every row's id_uuid with the *same* value, and (b) attempt
        // `MODIFY id BIGINT UNSIGNED NOT NULL` against a CHAR(36)
        // column, which coerces every UUID to 0. This drops any
        // stray `id_uuid` / `client_id_uuid` columns left
        // from an interrupted run, and runs the legacy-secret hasher.
        // Not actually sure how/why this would happen, but we were seeing
        // failures in some installs.
        if (!$this->oauthClientsIdIsStillInteger($prefix . 'oauth_clients')) {
            $this->dropStrayUuidShadowColumns();
            $this->hashLegacyClientSecrets();

            return;
        }

        DB::table('oauth_access_tokens')
            ->whereNotIn('client_id', fn ($q) => $q->select('id')->from('oauth_clients'))
            ->delete();
        DB::table('oauth_auth_codes')
            ->whereNotIn('client_id', fn ($q) => $q->select('id')->from('oauth_clients'))
            ->delete();
        DB::table('oauth_personal_access_clients')
            ->whereNotIn('client_id', fn ($q) => $q->select('id')->from('oauth_clients'))
            ->delete();

        $idMap = [];
        foreach (DB::table('oauth_clients')->pluck('id') as $oldId) {
            $idMap[(int) $oldId] = (string) Str::orderedUuid();
        }

        if (! Schema::hasColumn('oauth_clients', 'id_uuid')) {
            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->char('id_uuid', 36)->nullable()->after('id');
            });
        }
        if (! Schema::hasColumn('oauth_access_tokens', 'client_id_uuid')) {
            Schema::table('oauth_access_tokens', function (Blueprint $table) {
                $table->char('client_id_uuid', 36)->nullable()->after('client_id');
            });
        }
        if (! Schema::hasColumn('oauth_auth_codes', 'client_id_uuid')) {
            Schema::table('oauth_auth_codes', function (Blueprint $table) {
                $table->char('client_id_uuid', 36)->nullable()->after('client_id');
            });
        }
        if (! Schema::hasColumn('oauth_personal_access_clients', 'client_id_uuid')) {
            Schema::table('oauth_personal_access_clients', function (Blueprint $table) {
                $table->char('client_id_uuid', 36)->nullable()->after('client_id');
            });
        }

        foreach ($idMap as $oldId => $newUuid) {
            DB::table('oauth_clients')->where('id', $oldId)->update(['id_uuid' => $newUuid]);
            DB::table('oauth_access_tokens')->where('client_id', $oldId)->update(['client_id_uuid' => $newUuid]);
            DB::table('oauth_auth_codes')->where('client_id', $oldId)->update(['client_id_uuid' => $newUuid]);
            DB::table('oauth_personal_access_clients')->where('client_id', $oldId)->update(['client_id_uuid' => $newUuid]);
        }

        if (Schema::hasColumn('oauth_clients', 'id') && $this->isTiDB()) {
            $this->rebuildOauthClientsWithUuidPrimaryKey($prefix);
        } elseif (Schema::hasColumn('oauth_clients', 'id')) {
            // MySQL refuses DROP PRIMARY KEY on an AUTO_INCREMENT column,
            // so strip the AUTO_INCREMENT first via MODIFY.
            DB::statement("ALTER TABLE {$prefix}oauth_clients MODIFY id BIGINT UNSIGNED NOT NULL");
            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->dropPrimary('primary');
                $table->dropColumn('id');
            });
            DB::statement("ALTER TABLE {$prefix}oauth_clients CHANGE id_uuid id CHAR(36) NOT NULL FIRST");
            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->primary('id');
            });
        }

        if (Schema::hasColumn('oauth_access_tokens', 'client_id_uuid')) {
            Schema::table('oauth_access_tokens', function (Blueprint $table) {
                $table->dropColumn('client_id');
            });
            DB::statement("ALTER TABLE {$prefix}oauth_access_tokens CHANGE client_id_uuid client_id CHAR(36) NOT NULL");
        }

        if (Schema::hasColumn('oauth_auth_codes', 'client_id_uuid')) {
            Schema::table('oauth_auth_codes', function (Blueprint $table) {
                $table->dropColumn('client_id');
            });
            DB::statement("ALTER TABLE {$prefix}oauth_auth_codes CHANGE client_id_uuid client_id CHAR(36) NOT NULL");
        }

        if (Schema::hasColumn('oauth_personal_access_clients', 'client_id_uuid')) {
            Schema::table('oauth_personal_access_clients', function (Blueprint $table) {
                $table->dropColumn('client_id');
            });
            DB::statement("ALTER TABLE {$prefix}oauth_personal_access_clients CHANGE client_id_uuid client_id CHAR(36) NOT NULL");
        }

        $this->hashLegacyClientSecrets();
    }

    private function isTiDB(): bool
    {
        return str_contains((string) DB::selectOne('SELECT VERSION() AS version')->version, 'TiDB');
    }

    /**
     * TiDB stores an integer primary key as a clustered index and
     * rejects DROP PRIMARY KEY on it (error 8200), so the in-place
     * swap used for MySQL/MariaDB cannot run. Instead build a copy of
     * oauth_clients with a CHAR(36) primary key, copy every row using
     * the already-backfilled id_uuid as the new id, and swap tables.
     */
    private function rebuildOauthClientsWithUuidPrimaryKey(string $prefix): void
    {
        $hasApprovalColumns = Schema::hasColumn('oauth_clients', 'status');

        Schema::dropIfExists('oauth_clients_uuid');
        Schema::create('oauth_clients_uuid', function (Blueprint $table) use ($prefix, $hasApprovalColumns) {
            $table->char('id', 36)->primary();
            $table->unsignedBigInteger('user_id')->nullable()->index($prefix.'oauth_clients_user_id_index');
            $table->string('name');
            $table->string('secret', 100)->nullable();
            $table->string('provider')->nullable();
            $table->text('redirect');
            $table->boolean('personal_access_client');
            $table->boolean('password_client');
            $table->boolean('revoked');
            if ($hasApprovalColumns) {
                $table->string('status', 20)->default('approved')->index($prefix.'oauth_clients_status_index');
                $table->timestamp('approved_at')->nullable();
                $table->uuid('approved_by_id')->nullable();
                $table->string('registered_ip', 45)->nullable();
                $table->string('rejected_reason', 255)->nullable();
            }
            $table->timestamps();
        });

        $columns = array_values(array_diff(
            array_intersect(Schema::getColumnListing('oauth_clients_uuid'), Schema::getColumnListing('oauth_clients')),
            ['id']
        ));
        $columnList = implode(', ', array_map(fn (string $column) => "`{$column}`", $columns));

        DB::statement("INSERT INTO {$prefix}oauth_clients_uuid (`id`, {$columnList}) SELECT `id_uuid`, {$columnList} FROM {$prefix}oauth_clients");

        Schema::drop('oauth_clients');
        Schema::rename('oauth_clients_uuid', 'oauth_clients');
    }

    /**
     * True when oauth_clients.id is still a pre-conversion integer
     * type (bigint/int on an install where the bigint->uuid migration
     * never ran or only ran partially). Reads INFORMATION_SCHEMA
     * directly so the answer is unambiguous across MySQL and MariaDB
     * variants instead of relying on Doctrine type inference.
     */
    private function oauthClientsIdIsStillInteger(string $tableName): bool
    {
        $row = DB::selectOne(
            'SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME = ?'
            . ' AND COLUMN_NAME = ?',
            [$tableName, 'id']
        );

        if ($row === null) {
            return false;
        }

        $dataType = strtolower((string) ($row->DATA_TYPE ?? $row->data_type ?? ''));

        return in_array($dataType, ['bigint', 'int', 'integer', 'mediumint', 'smallint', 'tinyint'], true);
    }

    /**
     * Drop any `id_uuid` / `client_id_uuid` shadow columns left behind
     * by a prior interrupted run of this migration. Reached only from
     * the already-converted branch above, where the real `id` /
     * `client_id` columns are already CHAR(36) UUIDs and the shadows
     * are just orphaned scaffolding.
     */
    private function dropStrayUuidShadowColumns(): void
    {
        if (Schema::hasColumn('oauth_clients', 'id_uuid')) {
            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->dropColumn('id_uuid');
            });
        }
        foreach (['oauth_access_tokens', 'oauth_auth_codes', 'oauth_personal_access_clients'] as $table) {
            if (Schema::hasColumn($table, 'client_id_uuid')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('client_id_uuid');
                });
            }
        }
    }

    /**
     * Passport v13's Bridge\ClientRepository::validateClient bcrypt-verifies
     * the incoming client secret against oauth_clients.secret, so any
     * confidential OAuth client whose secret was stored as plaintext under
     * Passport v12 fails client auth silently after the upgrade. The
     * command is idempotent and skips rows that are already hashed, so
     * re-runs are no-ops on installs that have been through it.
     *
     * Public (PKCE) clients historically stored '' as the secret
     * sentinel (the Snipe-IT mobile app client is the canonical case).
     * passport:hash bcrypt-encodes that empty string, and Client::
     * confidential() then reads the non-empty hash as "confidential",
     * so the token-exchange rejects the mobile with invalid_client.
     * Null the secret back out on any row whose hash matches the
     * empty string so those clients revert to public.
     */
    private function hashLegacyClientSecrets(): void
    {
        // Inline the equivalent of `php artisan passport:hash --force`
        $hasher = app('hash');
        foreach (DB::table('oauth_clients')->whereNotNull('secret')->cursor() as $client) {
            $secret = $client->secret;
            if (!$hasher->isHashed($secret) || $hasher->needsRehash($secret)) {
                $secret = $hasher->make($secret);
                DB::table('oauth_clients')->where('id', $client->id)->update(['secret' => $secret]);
            }
            // Null the secret back out on any row whose
            // hash matches the empty string so the client reverts to
            // public.
            if ($hasher->check('', $secret)) {
                DB::table('oauth_clients')->where('id', $client->id)->update(['secret' => null]);
            }
        }
    }

    /**
     * SQLite / Postgres path: drop and recreate the four tables with
     * the UUID shape. SQLite can't ALTER a PRIMARY KEY column type
     * in-place (its INTEGER PRIMARY KEY is a rowid alias), so an
     * in-place migration like the MySQL path above is not possible.
     *
     * Safe because SQLite is only used by the test suite, which
     * seeds a fresh DB per run. Postgres isn't officially supported
     * for Snipe-IT production installs.
     */
    private function upSqliteOrPostgres(): void
    {
        // Carry over any existing rows the base migrations may have
        // seeded (none in the normal test boot, but this keeps the
        // migration idempotent on installs that ran passport:install
        // before this migration landed).
        $existingClients = DB::table('oauth_clients')->get();
        $idMap = [];
        foreach ($existingClients as $client) {
            $idMap[(string) $client->id] = (string) Str::orderedUuid();
        }

        Schema::dropIfExists('oauth_personal_access_clients');
        Schema::dropIfExists('oauth_auth_codes');
        Schema::dropIfExists('oauth_access_tokens');
        Schema::dropIfExists('oauth_clients');

        Schema::create('oauth_clients', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('name');
            $table->string('secret', 100)->nullable();
            $table->string('provider')->nullable();
            $table->text('redirect');
            $table->boolean('personal_access_client');
            $table->boolean('password_client');
            $table->boolean('revoked');
            $table->timestamps();
        });

        Schema::create('oauth_access_tokens', function (Blueprint $table) {
            $table->string('id', 100)->primary();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->char('client_id', 36);
            $table->string('name')->nullable();
            $table->text('scopes')->nullable();
            $table->boolean('revoked');
            $table->timestamps();
            $table->dateTime('expires_at')->nullable();
        });

        Schema::create('oauth_auth_codes', function (Blueprint $table) {
            $table->string('id', 100)->primary();
            $table->unsignedBigInteger('user_id')->index();
            $table->char('client_id', 36);
            $table->text('scopes')->nullable();
            $table->boolean('revoked');
            $table->dateTime('expires_at')->nullable();
        });

        Schema::create('oauth_personal_access_clients', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('client_id', 36);
            $table->timestamps();
        });

        foreach ($existingClients as $client) {
            DB::table('oauth_clients')->insert([
                'id' => $idMap[(string) $client->id],
                'user_id' => $client->user_id ?? null,
                'name' => $client->name,
                'secret' => $client->secret ?? null,
                'provider' => $client->provider ?? null,
                'redirect' => $client->redirect,
                'personal_access_client' => $client->personal_access_client,
                'password_client' => $client->password_client,
                'revoked' => $client->revoked,
                'created_at' => $client->created_at,
                'updated_at' => $client->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $prefix = DB::getTablePrefix();

        // Set sequential bigint IDs for existing UUID clients so related
        // rows can be re-linked. Done in PHP rather than via
        // bigIncrements (which would clash with the existing UUID PK on
        // the table).
        if (! Schema::hasColumn('oauth_clients', 'id_old')) {
            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->unsignedBigInteger('id_old')->nullable()->after('id');
            });
        }

        $counter = 0;
        $uuidToNewBigint = [];
        foreach (DB::table('oauth_clients')->orderBy('id')->pluck('id') as $uuid) {
            $counter++;
            $uuidToNewBigint[(string) $uuid] = $counter;
            DB::table('oauth_clients')->where('id', $uuid)->update(['id_old' => $counter]);
        }

        if (! Schema::hasColumn('oauth_access_tokens', 'client_id_old')) {
            Schema::table('oauth_access_tokens', function (Blueprint $table) {
                $table->unsignedBigInteger('client_id_old')->nullable()->after('client_id');
            });
        }
        if (! Schema::hasColumn('oauth_auth_codes', 'client_id_old')) {
            Schema::table('oauth_auth_codes', function (Blueprint $table) {
                $table->unsignedBigInteger('client_id_old')->nullable()->after('client_id');
            });
        }
        if (! Schema::hasColumn('oauth_personal_access_clients', 'client_id_old')) {
            Schema::table('oauth_personal_access_clients', function (Blueprint $table) {
                $table->unsignedBigInteger('client_id_old')->nullable()->after('client_id');
            });
        }

        // Re-link dependent rows. Any orphaned rows whose client_id has
        // no matching UUID client are deleted so the final NOT NULL
        // swap does not trip.
        DB::table('oauth_access_tokens')
            ->whereNotIn('client_id', fn ($q) => $q->select('id')->from('oauth_clients'))
            ->delete();
        DB::table('oauth_auth_codes')
            ->whereNotIn('client_id', fn ($q) => $q->select('id')->from('oauth_clients'))
            ->delete();
        DB::table('oauth_personal_access_clients')
            ->whereNotIn('client_id', fn ($q) => $q->select('id')->from('oauth_clients'))
            ->delete();

        foreach ($uuidToNewBigint as $uuid => $newBigint) {
            DB::table('oauth_access_tokens')->where('client_id', $uuid)->update(['client_id_old' => $newBigint]);
            DB::table('oauth_auth_codes')->where('client_id', $uuid)->update(['client_id_old' => $newBigint]);
            DB::table('oauth_personal_access_clients')->where('client_id', $uuid)->update(['client_id_old' => $newBigint]);
        }

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropPrimary('primary');
            $table->dropColumn('id');
        });
        DB::statement("ALTER TABLE {$prefix}oauth_clients CHANGE id_old id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT FIRST, ADD PRIMARY KEY (id)");

        Schema::table('oauth_access_tokens', function (Blueprint $table) {
            $table->dropColumn('client_id');
        });
        DB::statement("ALTER TABLE {$prefix}oauth_access_tokens CHANGE client_id_old client_id BIGINT UNSIGNED NOT NULL");

        Schema::table('oauth_auth_codes', function (Blueprint $table) {
            $table->dropColumn('client_id');
        });
        DB::statement("ALTER TABLE {$prefix}oauth_auth_codes CHANGE client_id_old client_id BIGINT UNSIGNED NOT NULL");

        Schema::table('oauth_personal_access_clients', function (Blueprint $table) {
            $table->dropColumn('client_id');
        });
        DB::statement("ALTER TABLE {$prefix}oauth_personal_access_clients CHANGE client_id_old client_id BIGINT UNSIGNED NOT NULL");
    }
};
