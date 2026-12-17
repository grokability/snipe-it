<?php

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

function runTwoFactorBackfillMigration(): void
{
    $path = database_path('migrations/2026_12_17_155647_encrypt_existing_two_factor_secrets_on_users_table.php');
    $migration = include $path;
    $migration->up();
}

test('a freshly stored secret is written encrypted at rest', function () {
    $user = User::factory()->create();

    $user->two_factor_secret = 'JBSWY3DPEHPK3PXP';
    $user->save();

    // Raw DB read bypasses the cast so the test sees what a database-read
    // attacker would see.
    $stored = DB::table('users')->where('id', $user->id)->value('two_factor_secret');

    expect($stored)->not->toBe('JBSWY3DPEHPK3PXP', 'two_factor_secret must not land on disk as plaintext.');
    expect(Crypt::decryptString($stored))->toBe('JBSWY3DPEHPK3PXP', 'Stored ciphertext must round-trip to the original base32 seed.');
});

test('reading the secret through the model returns the decoded base32 seed', function () {
    $user = User::factory()->create();
    $user->two_factor_secret = 'JBSWY3DPEHPK3PXP';
    $user->save();

    $fresh = User::find($user->id);

    expect($fresh->two_factor_secret)->toBe('JBSWY3DPEHPK3PXP', 'The cast must decrypt transparently on read.');
});

test('backfill migration encrypts a row that was already plaintext on disk', function () {
    $user = User::factory()->create();

    // Simulate a pre-fix row: write raw base32 directly into the column,
    // bypassing the cast.
    DB::table('users')->where('id', $user->id)->update(['two_factor_secret' => 'JBSWY3DPEHPK3PXP']);
    expect(DB::table('users')->where('id', $user->id)->value('two_factor_secret'))->toBe('JBSWY3DPEHPK3PXP');

    runTwoFactorBackfillMigration();

    $afterRaw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
    expect($afterRaw)->not->toBe('JBSWY3DPEHPK3PXP', 'Backfill must encrypt the on-disk value.');
    expect(Crypt::decryptString($afterRaw))->toBe('JBSWY3DPEHPK3PXP', 'Encrypted value must decrypt back to the original seed.');

    // And the model reads it correctly through the cast.
    expect(User::find($user->id)->two_factor_secret)->toBe('JBSWY3DPEHPK3PXP');
});

test('backfill migration is idempotent against already encrypted rows', function () {
    // Row that was written through the cast after the fix landed.
    $user = User::factory()->create();
    $user->two_factor_secret = 'JBSWY3DPEHPK3PXP';
    $user->save();

    $before = DB::table('users')->where('id', $user->id)->value('two_factor_secret');

    // Re-running the backfill must leave it alone (not double-encrypt).
    runTwoFactorBackfillMigration();

    $after = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
    expect($after)->toBe($before, 'Already-encrypted rows must not be re-encrypted by the backfill.');
    expect(Crypt::decryptString($after))->toBe('JBSWY3DPEHPK3PXP');
});

test('backfill migration skips null and empty rows', function () {
    $withNull = User::factory()->create();
    DB::table('users')->where('id', $withNull->id)->update(['two_factor_secret' => null]);

    $withEmpty = User::factory()->create();
    DB::table('users')->where('id', $withEmpty->id)->update(['two_factor_secret' => '']);

    runTwoFactorBackfillMigration();

    expect(DB::table('users')->where('id', $withNull->id)->value('two_factor_secret'))->toBeNull();
    expect((string) DB::table('users')->where('id', $withEmpty->id)->value('two_factor_secret'))->toBe('');
});

test('backfill handles a mixed batch of plaintext and already encrypted rows', function () {
    // Three users: plaintext, already-encrypted, and null. Backfill must
    // do the right thing for each without disturbing the others.
    $plain = User::factory()->create();
    DB::table('users')->where('id', $plain->id)->update(['two_factor_secret' => 'PLAINTEXTSEEDAAA']);

    $encrypted = User::factory()->create();
    $encrypted->two_factor_secret = 'ENCRYPTEDSEEDAAA';
    $encrypted->save();
    $encryptedBefore = DB::table('users')->where('id', $encrypted->id)->value('two_factor_secret');

    $nullish = User::factory()->create();
    DB::table('users')->where('id', $nullish->id)->update(['two_factor_secret' => null]);

    runTwoFactorBackfillMigration();

    // Plaintext row got wrapped.
    $plainAfter = DB::table('users')->where('id', $plain->id)->value('two_factor_secret');
    expect(Crypt::decryptString($plainAfter))->toBe('PLAINTEXTSEEDAAA');

    // Encrypted row untouched.
    expect(DB::table('users')->where('id', $encrypted->id)->value('two_factor_secret'))->toBe($encryptedBefore);

    // Null row untouched.
    expect(DB::table('users')->where('id', $nullish->id)->value('two_factor_secret'))->toBeNull();
});
