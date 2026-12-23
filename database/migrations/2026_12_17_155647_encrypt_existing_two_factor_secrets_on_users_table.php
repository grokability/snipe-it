<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill for the `two_factor_secret` encryption-at-rest cast added
 * to the User model.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Widen the column first. Original migration pinned it at
        // VARCHAR(32), which MySQL truncates the encrypted payload
        // into.
        Schema::table('users', function (Blueprint $table): void {
            $table->text('two_factor_secret')->nullable()->change();
        });

        DB::table('users')
            ->whereNotNull('two_factor_secret')
            ->where('two_factor_secret', '!=', '')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $stored = (string) $row->two_factor_secret;

                    try {
                        Crypt::decryptString($stored);
                        // Row is already encrypted
                        continue;
                    } catch (DecryptException) {
                        // Not encrypted.
                    }

                    try {
                        $encrypted = Crypt::encryptString($stored);
                    } catch (\Throwable $e) {
                        Log::warning('Failed to encrypt two_factor_secret for user '.$row->id.': '.$e->getMessage());

                        continue;
                    }

                    DB::table('users')
                        ->where('id', $row->id)
                        ->update(['two_factor_secret' => $encrypted]);
                }
            });
    }

    public function down(): void
    {
        // No-op
    }
};
