<?php

namespace Tests\Feature\ActionLogs;

use App\Models\Actionlog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function runCompanyWebhookLogMaskMigration(): void
{
    $migration = require database_path('migrations/2026_12_18_040243_mask_company_webhook_values_in_action_logs.php');
    $migration->up();
}

function makeLegacyCompanyWebhookLog(Company $company): Actionlog
{
    $metadata = [
        'name' => ['old' => 'Original company', 'new' => 'Renamed company'],
        'webhook_selected' => ['old' => 'slack', 'new' => 'general'],
        'webhook_endpoint' => ['old' => 'OLD-SECRET-webhook_endpoint', 'new' => 'NEW-SECRET-webhook_endpoint'],
    ];
    foreach (['webhook_channel', 'webhook_botname'] as $field) {
        $metadata[$field] = ['old' => 'OLD-VALUE-'.$field, 'new' => 'NEW-VALUE-'.$field];
    }

    return Actionlog::factory()->create([
        'item_type' => Company::class,
        'item_id' => $company->id,
        'action_type' => 'update',
        'log_meta' => json_encode($metadata),
    ]);
}

test('company webhook endpoints are masked while channel and bot name changes remain visible', function (?string $oldEndpoint, ?string $newEndpoint) {
    config(['app.webhook_allow_internal_targets' => true]);
    $this->actingAs(User::factory()->superuser()->create());
    $company = Company::factory()->create([
        'name' => 'Original company',
        'webhook_selected' => 'slack',
        'webhook_endpoint' => $oldEndpoint,
        'webhook_channel' => $oldEndpoint === null ? null : 'old-channel',
        'webhook_botname' => $oldEndpoint === null ? null : 'old-bot',
    ]);

    $company->fill([
        'name' => 'Renamed company',
        'webhook_selected' => 'general',
        'webhook_endpoint' => $newEndpoint,
        'webhook_channel' => $newEndpoint === null ? null : 'new-channel',
        'webhook_botname' => $newEndpoint === null ? null : 'new-bot',
    ]);
    expect($company->save())->toBeTrue();

    $raw = DB::table('action_logs')->where('item_type', Company::class)
        ->where('item_id', $company->id)->where('action_type', 'update')->sole()->log_meta;
    $metadata = json_decode($raw, true);

    expect($metadata['webhook_endpoint'])->toBe(['old' => '*************', 'new' => '*************']);
    foreach (['webhook_channel' => 'channel', 'webhook_botname' => 'bot'] as $field => $suffix) {
        expect($metadata[$field])->toBe([
            'old' => $oldEndpoint === null ? null : 'old-'.$suffix,
            'new' => $newEndpoint === null ? null : 'new-'.$suffix,
        ]);
    }
    expect($metadata['name'])->toBe(['old' => 'Original company', 'new' => 'Renamed company'])
        ->and($metadata['webhook_selected'])->toBe(['old' => 'slack', 'new' => 'general'])
        ->and($company->fresh()->webhook_endpoint)->toBe($newEndpoint);
})->with([
    'setting' => [null, 'https://webhooks.example.invalid/new-secret'],
    'rotating' => ['https://webhooks.example.invalid/old-secret', 'https://webhooks.example.invalid/new-secret'],
    'clearing' => ['https://webhooks.example.invalid/old-secret', null],
]);

test('legacy webhook history is masked regardless of viewer or company existence', function (bool $superuser, bool $deleted) {
    $viewer = User::factory()->create(['permissions' => json_encode(['superuser' => $superuser ? '1' : '0'])]);
    $company = Company::factory()->create();
    $log = makeLegacyCompanyWebhookLog($company);
    if ($deleted) {
        $company->forceDelete();
    }
    runCompanyWebhookLogMaskMigration();
    $this->actingAs($viewer);

    $metadata = json_decode($log->fresh()->log_meta, true);
    expect($metadata['webhook_endpoint'])->toBe(['old' => '*************', 'new' => '*************']);
    foreach (['webhook_channel', 'webhook_botname'] as $field) {
        expect($metadata[$field])->toBe(['old' => 'OLD-VALUE-'.$field, 'new' => 'NEW-VALUE-'.$field]);
    }
    expect($metadata['name']['new'])->toBe('Renamed company')
        ->and($metadata['webhook_selected']['new'])->toBe('general');
})->with([false, true])->with([false, true]);

test('company viewers and report viewers cannot read legacy webhook secrets through activity API', function (string $permission, bool $itemHistory) {
    $company = Company::factory()->create();
    $log = makeLegacyCompanyWebhookLog($company);
    $viewer = User::factory()->create(['permissions' => json_encode([$permission => '1'])]);
    $parameters = $itemHistory ? ['item_type' => 'company', 'item_id' => $company->id] : [];

    runCompanyWebhookLogMaskMigration();
    $response = $this->actingAsForApi($viewer)->getJson(route('api.activity.index', $parameters))->assertOk();
    $row = collect($response->json('rows'))->firstWhere('id', $log->id);

    expect($row)->not->toBeNull();
    expect($row['log_meta']['webhook_endpoint'])->toBe(['old' => '*************', 'new' => '*************']);
    foreach (['webhook_channel', 'webhook_botname'] as $field) {
        expect($row['log_meta'][$field])->toBe(['old' => 'OLD-VALUE-'.$field, 'new' => 'NEW-VALUE-'.$field]);
    }
    expect($response->getContent())->not->toContain('OLD-SECRET-', 'NEW-SECRET-');
})->with([
    'company history' => ['companies.view', true],
    'activity report' => ['reports.view', false],
]);

test('activity CSV masks legacy company webhook values', function () {
    $company = Company::factory()->create();
    makeLegacyCompanyWebhookLog($company);

    runCompanyWebhookLogMaskMigration();
    $csv = $this->actingAs(User::factory()->canViewReports()->create())
        ->post(route('reports.activity.post'))->assertOk()->streamedContent();

    expect($csv)->toContain('webhook_endpoint', '*************', 'Renamed company',
        'OLD-VALUE-webhook_channel', 'NEW-VALUE-webhook_channel',
        'OLD-VALUE-webhook_botname', 'NEW-VALUE-webhook_botname')
        ->not->toContain('OLD-SECRET-', 'NEW-SECRET-');
});

test('activity search cannot probe legacy company webhook values', function (string $permission, bool $itemHistory) {
    $company = Company::factory()->create();
    $log = makeLegacyCompanyWebhookLog($company);
    $viewer = User::factory()->create(['permissions' => json_encode([$permission => '1'])]);
    $parameters = $itemHistory ? ['item_type' => 'company', 'item_id' => $company->id] : [];
    $parameters['search'] = 'OLD-SECRET-webhook_endpoint';

    runCompanyWebhookLogMaskMigration();
    $this->actingAsForApi($viewer)->getJson(route('api.activity.index', $parameters))
        ->assertOk()->assertJsonPath('total', 0)->assertJsonPath('rows', []);

    $parameters['search'] = 'Renamed company';
    $response = $this->getJson(route('api.activity.index', $parameters))->assertOk();
    expect(collect($response->json('rows'))->pluck('id'))->toContain($log->id);
})->with([
    'company history' => ['companies.view', true],
    'activity report' => ['reports.view', false],
]);

test('malformed legacy company metadata cannot return unmasked values', function (string $metadata) {
    $log = Actionlog::factory()->create([
        'item_type' => Company::class,
        'item_id' => 1,
        'log_meta' => $metadata,
    ]);

    runCompanyWebhookLogMaskMigration();

    expect($log->fresh()->getRawOriginal('log_meta'))->toBeNull();
})->with([
    'invalid JSON' => ['{"webhook_endpoint":"SECRET"'],
    'JSON scalar' => ['"SECRET"'],
]);

test('webhook redaction preserves unrelated history and is safe to rerun', function () {
    $company = Company::factory()->create();
    $log = makeLegacyCompanyWebhookLog($company);
    $timestamp = '2020-01-02 03:04:05';
    DB::table('action_logs')->where('id', $log->id)->update([
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
        'deleted_at' => $timestamp,
    ]);
    $plainMetadata = '{ "name": {"old": "Before", "new": "After"} }';
    $ordinaryLog = Actionlog::factory()->create([
        'item_type' => Company::class,
        'item_id' => $company->id,
        'log_meta' => $plainMetadata,
    ]);
    $otherLog = Actionlog::factory()->create([
        'item_type' => User::class,
        'item_id' => User::factory(),
        'log_meta' => $log->getRawOriginal('log_meta'),
    ]);
    $otherMetadata = $otherLog->getRawOriginal('log_meta');

    runCompanyWebhookLogMaskMigration();

    $redacted = DB::table('action_logs')->where('id', $log->id)->first();
    expect($redacted->log_meta)->not->toContain('OLD-SECRET-', 'NEW-SECRET-')
        ->and($redacted->created_at)->toBe($timestamp)
        ->and($redacted->updated_at)->toBe($timestamp)
        ->and($redacted->deleted_at)->toBe($timestamp)
        ->and($ordinaryLog->fresh()->getRawOriginal('log_meta'))->toBe($plainMetadata)
        ->and($otherLog->fresh()->getRawOriginal('log_meta'))->toBe($otherMetadata);

    runCompanyWebhookLogMaskMigration();

    expect(DB::table('action_logs')->where('id', $log->id)->value('log_meta'))->toBe($redacted->log_meta);
});

test('webhook redaction processes more than one batch including malformed rows', function () {
    $company = Company::factory()->create();
    $row = [
        'item_type' => Company::class,
        'item_id' => $company->id,
        'action_type' => 'update',
        'log_meta' => '{"webhook_endpoint":{"old":"BATCH-SECRET","new":"BATCH-SECRET"}}',
    ];
    foreach (array_chunk(array_fill(0, 501, $row), 100) as $rows) {
        DB::table('action_logs')->insert($rows);
    }
    $firstId = DB::table('action_logs')->where('item_type', Company::class)
        ->where('action_type', 'update')->min('id');
    DB::table('action_logs')->where('id', $firstId)->update(['log_meta' => 'MALFORMED-SECRET']);

    runCompanyWebhookLogMaskMigration();

    $rows = DB::table('action_logs')->where('item_type', Company::class)->where('action_type', 'update')->pluck('log_meta');
    expect($rows)->toHaveCount(501)
        ->and($rows->filter(fn (?string $value): bool => $value === null))->toHaveCount(1)
        ->and($rows->filter(fn (?string $value): bool => $value !== null && str_contains($value, '*************')))->toHaveCount(500)
        ->and($rows->implode(''))->not->toContain('SECRET');
});

test('webhook-only changes are audited and unchanged webhook values do not create extra events', function () {
    config(['app.webhook_allow_internal_targets' => true]);
    $company = Company::factory()->create([
        'webhook_endpoint' => 'https://webhooks.example.invalid/old-secret',
    ]);
    $company->webhook_endpoint = 'https://webhooks.example.invalid/new-secret';

    expect($company->save())->toBeTrue();

    $logs = DB::table('action_logs')->where('item_type', Company::class)
        ->where('item_id', $company->id)->where('action_type', 'update')->get();

    expect($logs)->toHaveCount(1)
        ->and(json_decode($logs->sole()->log_meta, true))->toBe([
            'webhook_endpoint' => ['old' => '*************', 'new' => '*************'],
        ]);

    $company->webhook_endpoint = 'https://webhooks.example.invalid/new-secret';
    expect($company->save())->toBeTrue()
        ->and(DB::table('action_logs')->where('item_type', Company::class)
            ->where('item_id', $company->id)->where('action_type', 'update')->count())->toBe(1);
});

test('webhook migration redacts nonstandard field entries without adding unrelated fields', function (mixed $entry) {
    $company = Company::factory()->create();
    $log = Actionlog::factory()->create([
        'item_type' => Company::class,
        'item_id' => $company->id,
        'log_meta' => json_encode([
            'webhook_endpoint' => $entry,
            'name' => ['old' => 'Original', 'new' => 'Updated'],
        ]),
    ]);

    runCompanyWebhookLogMaskMigration();

    expect(json_decode($log->fresh()->getRawOriginal('log_meta'), true))->toBe([
        'webhook_endpoint' => ['old' => '*************', 'new' => '*************'],
        'name' => ['old' => 'Original', 'new' => 'Updated'],
    ]);
})->with([
    'scalar field value' => ['legacy-secret'],
    'only an old value' => [['old' => 'legacy-secret']],
    'null field value' => [null],
]);
