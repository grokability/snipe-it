<?php

namespace Tests\Feature\Importer\Api;

use App\Models\Import;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

const LOCK_KEY = 'backup-restore:running';

beforeEach(function () {
    Cache::store('file')->forget(LOCK_KEY);
});

afterEach(function () {
    Cache::store('file')->forget(LOCK_KEY);
});

test('bogus import id with run-backup does not trigger a backup', function () {
    Artisan::spy();

    $actor = User::factory()->canImport()->create();

    $this->actingAsForApi($actor);
    $this->postJson(
        route('api.imports.importFile', ['import' => 999999]),
        ['import-type' => 'asset', 'run-backup' => 1],
    )->assertStatus(500);

    Artisan::shouldNotHaveReceived('call', function ($command) {
        return $command === 'snipeit:backup';
    });
});

test('foreign owned import with run-backup does not trigger a backup', function () {
    Artisan::spy();

    $attacker = User::factory()->canImport()->create();
    $owner = User::factory()->canImport()->create();
    $import = Import::factory()->create(['created_by' => $owner->id]);

    $this->actingAsForApi($attacker);
    $this->postJson(
        route('api.imports.importFile', ['import' => $import->id]),
        ['import-type' => 'asset', 'run-backup' => 1],
    )->assertStatus(500);

    Artisan::shouldNotHaveReceived('call', function ($command) {
        return $command === 'snipeit:backup';
    });
});

test('request with run-backup is rejected when the shared backup lock is held', function () {
    Artisan::spy();

    $actor = User::factory()->canImport()->create();
    $import = Import::factory()->create(['created_by' => $actor->id]);

    Cache::store('file')->put(
        LOCK_KEY,
        true,
        now()->addMinutes(30),
    );

    $this->actingAsForApi($actor);
    $this->postJson(
        route('api.imports.importFile', ['import' => $import->id]),
        ['import-type' => 'asset', 'run-backup' => 1],
    )->assertStatus(409)
        ->assertJsonFragment([
            'messages' => trans('general.operation_already_running', [
                'operation' => trans('general.backup_or_restore'),
            ]),
        ]);

    Artisan::shouldNotHaveReceived('call', function ($command) {
        return $command === 'snipeit:backup';
    });
});

test('owner with run-backup on their own import fires one backup, stamps the row, and releases the lock', function () {
    Artisan::spy();

    $actor = User::factory()->canImport()->create();
    $import = Import::factory()->create(['created_by' => $actor->id]);

    $this->actingAsForApi($actor);
    $this->postJson(
        route('api.imports.importFile', ['import' => $import->id]),
        ['import-type' => 'asset', 'run-backup' => 1],
    );

    Artisan::shouldHaveReceived('call')
        ->withArgs(fn (...$args) => ($args[0] ?? null) === 'snipeit:backup')
        ->once();

    // Deliberately NOT running backup:clean from this path: Spatie's
    // cleanup evicts oldest-first to fit the size cap, so an attacker
    // churning pre-import backups could force the admin's legitimate
    // older archives out of retention. The daily scheduler still
    // applies the cap on its normal cadence.
    Artisan::shouldNotHaveReceived('call', function ($command) {
        return $command === 'backup:clean';
    });

    expect(Cache::store('file')->has(LOCK_KEY))->toBeFalse();
    expect($import->fresh()->pre_import_backup_at)->not->toBeNull();
});

test('second run-backup call on an already-stamped import does not fire another backup', function () {
    Artisan::spy();

    $actor = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $actor->id,
        'pre_import_backup_at' => now()->subMinute(),
    ]);
    $stampedAt = $import->pre_import_backup_at;

    $this->actingAsForApi($actor);
    $this->postJson(
        route('api.imports.importFile', ['import' => $import->id]),
        ['import-type' => 'asset', 'run-backup' => 1],
    );

    Artisan::shouldNotHaveReceived('call', function ($command) {
        return in_array($command, ['snipeit:backup', 'backup:clean'], true);
    });

    expect($import->fresh()->pre_import_backup_at->equalTo($stampedAt))->toBeTrue();
});

test('request without run-backup does not touch the backup lock', function () {
    Artisan::spy();

    $actor = User::factory()->canImport()->create();
    $import = Import::factory()->create(['created_by' => $actor->id]);

    $this->actingAsForApi($actor);
    $this->postJson(
        route('api.imports.importFile', ['import' => $import->id]),
        ['import-type' => 'asset'],
    );

    Artisan::shouldNotHaveReceived('call', function ($command) {
        return $command === 'snipeit:backup';
    });

    expect(Cache::store('file')->has(LOCK_KEY))->toBeFalse();
});
