<?php

use App\Models\Asset;
use App\Models\CustomField;
use App\Models\User;

function makeActionAsset(array $fieldAttributes = [], ?string $value = '1185447308'): array
{
    $field = CustomField::factory()->create(array_merge([
        'name' => 'Remote Reference',
        'action_enabled' => true,
        'action_label' => 'Connect to device',
        'action_url_template' => 'anydesk:{VALUE}',
        'action_new_tab' => false,
    ], $fieldAttributes));

    $asset = Asset::factory()->hasMultipleCustomFields([$field])->create();

    if ($value !== null) {
        $asset->custom_fill([$field->db_column => $value]);
        $asset->save();
    }

    return [$asset, $field];
}

it('shows an enabled custom field action on the asset detail page', function () {
    [$asset] = makeActionAsset();

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk()
        ->assertSee('Connect to device')
        ->assertSee('href="anydesk:1185447308"', false);
});

it('does not show a disabled custom field action', function () {
    [$asset] = makeActionAsset(['action_enabled' => false]);

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk()
        ->assertDontSee('Connect to device');
});

it('does not show an action for an empty custom field', function () {
    [$asset] = makeActionAsset(value: null);

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk()
        ->assertDontSee('Connect to device');
});

it('opens an action in a new tab when configured', function () {
    [$asset] = makeActionAsset(['action_new_tab' => true]);

    $response = $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk();

    $response->assertSee('href="anydesk:1185447308"', false)
        ->assertSee('target="_blank"', false)
        ->assertSee('rel="noopener noreferrer"', false);
});

it('does not render custom field actions for encrypted fields', function () {
    [$asset] = makeActionAsset(['field_encrypted' => true]);

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk()
        ->assertDontSee('Connect to device');
});

it('requires asset view permission to see the action', function () {
    [$asset] = makeActionAsset();

    $this->actingAs(User::factory()->create())
        ->get(route('hardware.show', $asset))
        ->assertForbidden();
});
