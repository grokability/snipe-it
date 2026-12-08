<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $lockKey = 'backup-restore:running';

    Cache::store('file')->forget($lockKey);
});

afterEach(function () {
    $lockKey = 'backup-restore:running';

    Cache::store('file')->forget($lockKey);
});

test('backup is rejected when the lock is already held', function () {
    $lockKey = 'backup-restore:running';

    Artisan::spy();
    Cache::store('file')->put($lockKey, true, now()->addMinutes(30));

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.backups.create'))
        ->assertSessionHas('error', trans('general.operation_already_running', ['operation' => trans('general.backup_or_restore')]));

    Artisan::shouldNotHaveReceived('call', function ($command) {
        return $command === 'snipeit:backup';
    });
});

test('restore is rejected when the lock is already held', function () {
    $lockKey = 'backup-restore:running';

    Artisan::spy();
    Cache::store('file')->put($lockKey, true, now()->addMinutes(30));

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.backups.restore', 'latest-manual-backup-2026-01-01-00-00-00.zip'))
        ->assertSessionHas('error', trans('general.operation_already_running', ['operation' => trans('general.backup_or_restore')]));

    Artisan::shouldNotHaveReceived('call', function ($command) {
        return in_array($command, ['snipeit:restore', 'db:wipe'], true);
    });
});

test('backup releases the lock after the artisan call returns', function () {
    $lockKey = 'backup-restore:running';

    Artisan::spy();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.backups.create'));

    expect(Cache::store('file')->has($lockKey))->toBeFalse('postBackups must release the shared backup+restore lock after Artisan returns.');
});

test('backups index exposes the running state to the view', function () {
    $lockKey = 'backup-restore:running';

    Cache::store('file')->put($lockKey, true, now()->addMinutes(30));

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('settings.backups.index'))
        ->assertOk()
        ->assertViewHas('backupRestoreRunning', true)
        ->assertSee(trans('general.operation_already_running', ['operation' => trans('general.backup_or_restore')]));
});

test('backups index reports running false when the lock is absent', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('settings.backups.index'))
        ->assertOk()
        ->assertViewHas('backupRestoreRunning', false);
});
