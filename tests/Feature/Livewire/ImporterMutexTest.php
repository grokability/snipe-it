<?php

use App\Livewire\Importer;
use App\Models\Import;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

/**
 * Regression coverage for the per-file import mutex. Two admins (or
 * two tabs) attempting to process the SAME import file concurrently
 * would double-insert rows and race the slice index that drives the
 * per-slice API POSTs. Different files stay independent because the
 * key is scoped by file id.
 */
beforeEach(function () {
    flushImportLocks();
});

afterEach(function () {
    flushImportLocks();
});

function flushImportLocks(): void
{
    foreach (Import::query()->pluck('id') as $id) {
        Cache::store('file')->forget('import:'.$id.':running');
    }
}

test('start processing is rejected when the files lock is held', function () {
    $this->actingAs(User::factory()->superuser()->create());
    $file = Import::factory()->create();

    Cache::store('file')->put($file->lockKey(), true, now()->addMinutes(30));

    $component = Livewire::test(Importer::class)
        ->set('activeFileId', $file->id)
        ->call('startProcessing');

    $component->assertSet('processing', false);
    $component->assertSet('message_type', 'danger');
    $component->assertSet('message', trans('general.operation_already_running', [
        'operation' => trans('general.import'),
    ]));
});

test('locks are scoped per file so a second file can still start', function () {
    $this->actingAs(User::factory()->superuser()->create());
    [$fileA, $fileB] = Import::factory()->count(2)->create();

    Cache::store('file')->put($fileA->lockKey(), true, now()->addMinutes(30));

    $component = Livewire::test(Importer::class)
        ->set('activeFileId', $fileB->id)
        ->call('startProcessing');

    $component->assertSet('processing', true);
    expect(Cache::store('file')->has($fileA->lockKey()))->toBeTrue();
    expect(Cache::store('file')->has($fileB->lockKey()))->toBeTrue();
});

test('stop processing releases the lock', function () {
    $this->actingAs(User::factory()->superuser()->create());
    $file = Import::factory()->create();

    $component = Livewire::test(Importer::class)
        ->set('activeFileId', $file->id)
        ->call('startProcessing');

    expect(Cache::store('file')->has($file->lockKey()))->toBeTrue();

    $component->call('stopProcessing');

    expect(Cache::store('file')->has($file->lockKey()))->toBeFalse();
});
