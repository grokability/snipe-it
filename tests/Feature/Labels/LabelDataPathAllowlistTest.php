<?php

namespace Tests\Feature\Labels;

use App\Models\Asset;
use App\Models\Labels\FieldOption;
use App\Models\Labels\LabelPreviewAsset;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\User;
use App\Services\Placeholders\LabelPlaceholderAllowlist;
use App\Services\Placeholders\PlaceholderResolver;
use Illuminate\Support\Facades\Hash;

/**
 * GHSA-35xv-pvrh-m673: the label preview endpoint previously honored
 * every `settings[label2_*]` override from the query string, and
 * `FieldOption::getValue()` walked the dotted path with
 * `$model->{$segment}` with no allowlist. The preview asset lazy-
 * loaded the real Status row, which exposed the real
 * `status.adminuser.*` chain, so any authenticated caller could print
 * the superuser's bcrypt password hash and decrypted TOTP seed into
 * the returned PDF by supplying `label2_fields=X=status.adminuser.password`.
 *
 * Three layers close the hole:
 *   1. `LabelsController::show()` now authorizes `view` on Asset so
 *      an auth-only caller can no longer reach the endpoint.
 *   2. `settings[label2_*]` overrides are only honored for superusers
 *      (the Settings UI that writes them is already superuser-only).
 *   3. `FieldOption::getValue()` delegates to a PlaceholderResolver
 *      with a `LabelPlaceholderAllowlist` that enumerates the exact
 *      dropdown values from label2-field-definitions.blade.php plus
 *      non-encrypted custom-field columns. Everything else resolves
 *      to null without touching the object graph.
 *
 * These tests pin each layer and the three-way attack path.
 */
beforeEach(function () {
    // Each HTTP test's response is a PDF streamed via TCPDF to stdout.
    // Buffer it so it doesn't bleed into test output.
    $this->outerObLevel = ob_get_level();
    ob_start();
});

afterEach(function () {
    while (ob_get_level() > ($this->outerObLevel ?? 0)) {
        ob_end_clean();
    }
    LabelPlaceholderAllowlist::flushCache();
});

test('resolver rejects a known-sensitive path on the status chain', function () {
    $status = Statuslabel::factory()->create();
    $asset = Asset::factory()->create(['status_id' => $status->id]);

    $resolver = new PlaceholderResolver;
    $allowlist = new LabelPlaceholderAllowlist;

    expect($resolver->resolve($asset, 'status.adminuser.password', $allowlist))->toBeNull();
    expect($resolver->resolve($asset, 'status.adminuser.two_factor_secret', $allowlist))->toBeNull();
    expect($resolver->resolve($asset, 'status.adminuser.remember_token', $allowlist))->toBeNull();
    expect($resolver->resolve($asset, 'status.adminuser.permissions', $allowlist))->toBeNull();
    expect($resolver->resolve($asset, 'status.adminuser.email', $allowlist))->toBeNull();
});

test('resolver accepts the enumerated built-in paths', function () {
    $asset = Asset::factory()->create([
        'name' => 'Legitimate Device',
        'asset_tag' => 'ALLOW-01',
        'serial' => 'SER-001',
    ]);

    $resolver = new PlaceholderResolver;
    $allowlist = new LabelPlaceholderAllowlist;

    expect($resolver->resolve($asset, 'asset_tag', $allowlist))->toBe('ALLOW-01');
    expect($resolver->resolve($asset, 'name', $allowlist))->toBe('Legitimate Device');
    expect($resolver->resolve($asset, 'serial', $allowlist))->toBe('SER-001');
    expect($resolver->resolve($asset, 'model.name', $allowlist))->not->toBeNull();
    expect($resolver->resolve($asset, 'status.name', $allowlist))->not->toBeNull();
});

test('FieldOption::getValue returns null for a malicious dataSource', function () {
    $attack = FieldOption::fromString('PWHASH=status.adminuser.password');
    $totp = FieldOption::fromString('TOTP=status.adminuser.two_factor_secret');

    $preview = LabelPreviewAsset::make();

    expect($attack->getValue($preview))->toBeNull();
    expect($totp->getValue($preview))->toBeNull();
});

test('allowlist short-circuits before any relation access on the preview asset', function () {
    // The reporter's attack chain depends on the preview asset's
    // `status` relation lazy-loading the real Statuslabel row, which
    // then lazy-loads the real superuser via `adminuser`. The fix
    // must refuse the malicious dataSource BEFORE touching the
    // asset's object graph, otherwise the fact that no value is
    // returned wouldn't stop the Statuslabel + User rows from being
    // materialized (and therefore exposed through other side
    // channels like a future serialization change).
    $preview = LabelPreviewAsset::make();
    expect($preview->relationLoaded('status'))->toBeFalse();

    $attack = FieldOption::fromString('PWHASH=status.adminuser.password');
    $attack->getValue($preview);

    expect($preview->relationLoaded('status'))->toBeFalse();
});

test('legitimate dataSource still lazy-loads the needed relation', function () {
    // Regression: a legitimate `status.name` path has to traverse
    // through the status relation, so relation loading on allowed
    // paths must still work normally.
    $preview = LabelPreviewAsset::make();

    $legit = FieldOption::fromString('Status=status.name');
    expect($legit->getValue($preview))->not->toBeNull();
    expect($preview->relationLoaded('status'))->toBeTrue();
});

test('non-superuser without assets.view is refused at the route', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('labels.show', ['labelName' => 'DefaultLabel']))
        ->assertForbidden();
});

test('authenticated caller with assets.view can still print a legitimate label', function () {
    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('labels.show', ['labelName' => 'DefaultLabel']))
        ->assertOk();
});

test('non-super with assets.view cannot override label2_fields from the query string', function () {
    // The stored label2_fields pins the printed fields. A non-super
    // query-string override must not replace that pin, so even if the
    // caller supplied a malicious dataSource, the stored (admin-
    // curated) value is what the renderer sees.
    Setting::factory()->create(['label2_fields' => 'Name=name']);

    $pwdPlaintext = 'MARKER-r82-not-leaked-9Qz!';
    $superUser = User::factory()->superuser()->create([
        'password' => Hash::make($pwdPlaintext),
    ]);
    $status = Statuslabel::factory()->create(['created_by' => $superUser->id]);
    $status->id = 1;
    $status->save();

    ob_start();
    $response = $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('labels.show', ['labelName' => 'DefaultLabel'])
            .'?settings[label2_enable]=1'
            .'&settings[label2_fields]=PWHASH%3Dstatus.adminuser.password');
    $pdfBytes = ob_get_clean();

    $response->assertOk();
    // The attack hash never enters the PDF because the override is
    // refused for non-supers.
    expect(str_contains($pdfBytes, $superUser->password))->toBeFalse();
});

test('even a superuser cannot pierce the allowlist with status.adminuser.password', function () {
    // Superusers can override label2_fields from the query string, but
    // the data-path allowlist still refuses the attack path. Belt and
    // suspenders, the Settings UI only offers safe paths and the
    // allowlist enforces it at the renderer.
    $pwdPlaintext = 'MARKER-super-r82-not-leaked-9Qz!';
    $superUser = User::factory()->superuser()->create([
        'password' => Hash::make($pwdPlaintext),
    ]);
    $status = Statuslabel::factory()->create(['created_by' => $superUser->id]);
    $status->id = 1;
    $status->save();

    ob_start();
    $response = $this->actingAs($superUser)
        ->get(route('labels.show', ['labelName' => 'DefaultLabel'])
            .'?settings[label2_enable]=1'
            .'&settings[label2_fields]=PWHASH%3Dstatus.adminuser.password');
    $pdfBytes = ob_get_clean();

    $response->assertOk();
    expect(str_contains($pdfBytes, $superUser->password))->toBeFalse();
});
