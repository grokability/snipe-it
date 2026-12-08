<?php

use App\Livewire\Importer;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('livewire rejects client writes to required field model map', function () {
    // Livewire's #[Locked] attribute throws
    // CannotUpdateLockedPropertyException on any update() path (which
    // is what the Livewire test helper's set() method goes through).
    // A pre-fix component without the attribute would silently accept
    // the write and expose the sink.
    $this->expectException(CannotUpdateLockedPropertyException::class);

    Livewire::actingAs(User::factory()->canImport()->create())
        ->test(Importer::class)
        ->set('required_field_model_map', [
            'asset' => ['Pwn\\DoesNotExist', ['item_name' => 'name']],
        ]);
});

test('required for type rejects a class that does not implement importable', function () {
    // Even if a Livewire regression ever bypasses #[Locked],
    // the Importable marker-interface check in
    // requiredForType() must still refuse to dispatch into a class
    // that has not opted in.
    $component = new Importer;

    $component->required_field_model_map = [
        'asset' => [\Illuminate\Support\Carbon::class, ['item_name' => 'name']],
    ];

    expect($component->requiredForType('asset'))->toBe([]);
});

test('required for type rejects a class that does not exist', function () {
    // Separate case: non-existent class names must not reach `new`.
    // The pre-fix behavior would throw Error: Class not found. Post-
    // fix, the method short-circuits to [] because class_exists() is
    // false.
    $component = new Importer;

    $component->required_field_model_map = [
        'asset' => ['Pwn\\DoesNotExist', ['item_name' => 'name']],
    ];

    expect($component->requiredForType('asset'))->toBe([]);
});

test('required for type still works for a whitelisted class', function () {
    // Positive-path: the pre-fix behavior for a legitimate type still
    // works. Location is in ALLOWED_IMPORT_MODEL_CLASSES, so the
    // method walks Location::getRules() and returns the "name"
    // importer key because Location::$rules marks name as required.
    // (Asset is in the allowlist too but Asset::$rules["name"] is
    // nullable, so it would not surface in the required list.)
    $component = new Importer;

    $required = $component->requiredForType('location');

    expect($required)->toContain('name');
});

test('required for type rejects unknown types without dispatch', function () {
    // Unknown $type keys fall through to the empty-array path before
    // the allowlist check, so an attacker who can only influence the
    // scalar $type (not the map) also gets a safe no-op.
    $component = new Importer;

    expect($component->requiredForType('nonexistent-type'))->toBe([]);
    expect($component->requiredForType(''))->toBe([]);
    expect($component->requiredForType(null))->toBe([]);
});

test('asset history short circuit bypasses the dispatch entirely', function () {
    // assetHistory has no backing model, so requiredForType returns
    // its hardcoded required-column list before the class-dispatch
    // branch runs. Confirms the existing short-circuit is intact.
    $component = new Importer;

    expect($component->requiredForType('assetHistory'))->toBe(['asset_tag', 'full_name', 'checkout_date']);
});

test('boot rejects action calls from a caller without import permission', function () {
    $authorized = User::factory()->canImport()->create();
    $unauthorized = User::factory()->create();

    $component = Livewire::actingAs($authorized)->test(Importer::class);

    // Simulate the "permission revoked mid-session" case: swap auth
    // to a caller without `import` and attempt an action. boot()
    // runs before the action and Livewire converts the resulting
    // AuthorizationException to a 403 status on the component.
    Auth::login($unauthorized);

    $component->call('nextStep')->assertStatus(403);
});

test('mount still rejects unauthorized callers', function () {
    // Baseline: boot() firing in the same request means an initial
    // mount by an unauthorized caller still fails. Guards against a
    // future refactor that accidentally weakens boot without noticing.
    Livewire::actingAs(User::factory()->create())
        ->test(Importer::class)
        ->assertStatus(403);
});

test('every class in the map implements importable', function () {
    // Every class pointer in $required_field_model_map
    // must implement the Importable marker interface, or the
    // defense-in-depth check in requiredForType() will refuse the
    // dispatch for a legitimate type. Catches the case where someone
    // adds a new import type to the map without also adding
    // `implements Importable` to the model class.
    $component = new Importer;

    foreach ($component->required_field_model_map as $type => $entry) {
        [$modelClass] = $entry;
        expect(is_subclass_of($modelClass, \App\Models\Contracts\Importable::class))->toBeTrue("map entry for type '{$type}' points at '{$modelClass}' which does not implement \\App\\Models\\Contracts\\Importable");
    }
});
