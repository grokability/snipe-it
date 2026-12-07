<?php

use App\Models\Category;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\Location;
use App\Models\User;

function commonPayload(): array
{
    // Minimum-viable payload for the create + update forms. The
    // per-type methods below merge model-specific requireds in.
    return [
        'company_id' => Company::factory()->create()->id,
        'location_id' => Location::factory()->create()->id,
    ];
}

function consumablePayload(): array
{
    return array_merge(commonPayload(), [
        'name' => 'Test Consumable',
        'category_id' => Category::factory()->forConsumables()->create()->id,
        'qty' => 5,
    ]);
}

function componentPayload(): array
{
    return array_merge(commonPayload(), [
        'name' => 'Test Component',
        'category_id' => Category::factory()->forComponents()->create()->id,
        'qty' => 5,
        'serial' => 'C-'.uniqid(),
    ]);
}

function licensePayload(): array
{
    return array_merge(commonPayload(), [
        'name' => 'Test License',
        'category_id' => Category::factory()->forLicenses()->create()->id,
        'seats' => 3,
    ]);
}

/**
 * Form-submit boundary coverage for the requestable checkbox on the
 * consumable / component / license edit + create screens. The
 * factory-create paths exercised by the sibling *RequestTest files
 * bypass the controller entirely, so a controller that silently
 * drops `requestable` on `$request->input(...)` would have every
 * request-flow test still pass. These POST through the actual
 * controller so an omitted field surfaces as a regression here.
 *
 * Unchecked checkbox coverage is important on its own: HTML forms
 * do not submit unchecked checkboxes at all. The controller must
 * coerce the missing key to false or "unchecking the box" would
 * silently do nothing.
 */
test('consumable create form persists requestable when checked', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('consumables.store'), consumablePayload() + ['requestable' => '1'])
        ->assertRedirect();

    expect((bool) Consumable::where('name', 'Test Consumable')->sole()->requestable)->toBeTrue();
});

test('consumable update can uncheck requestable', function () {
    $consumable = Consumable::factory()->create(['requestable' => true]);

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('consumables.update', $consumable), array_merge(
            consumablePayload(),
            ['name' => $consumable->name],
            // Deliberately no `requestable` key - matches the shape
            // a browser sends when the box is unchecked.
        ))
        ->assertRedirect();

    expect((bool) $consumable->fresh()->requestable)->toBeFalse();
});

test('component create form persists requestable when checked', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('components.store'), componentPayload() + ['requestable' => '1'])
        ->assertRedirect();

    expect((bool) Component::where('name', 'Test Component')->sole()->requestable)->toBeTrue();
});

test('component update can uncheck requestable', function () {
    $component = Component::factory()->create(['requestable' => true]);

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('components.update', $component), array_merge(
            componentPayload(),
            ['name' => $component->name, 'serial' => $component->serial],
        ))
        ->assertRedirect();

    expect((bool) $component->fresh()->requestable)->toBeFalse();
});

test('license create form persists requestable when checked', function () {
    // License store() also needs a serial-shaped identity or seats
    // validation may bite - the payload's seats=3 handles it.
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('licenses.store'), licensePayload() + ['requestable' => '1'])
        ->assertRedirect();

    expect((bool) License::where('name', 'Test License')->sole()->requestable)->toBeTrue();
});

test('license update can uncheck requestable', function () {
    $license = License::factory()->create(['requestable' => true]);

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('licenses.update', $license), array_merge(
            licensePayload(),
            ['name' => $license->name, 'seats' => $license->seats],
        ))
        ->assertRedirect();

    expect((bool) $license->fresh()->requestable)->toBeFalse();
});
