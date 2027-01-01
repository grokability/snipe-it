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

it('renders two actions from different custom fields on the same asset', function () {
    $first = CustomField::factory()->create([
        'name' => 'Remote ID',
        'action_enabled' => true,
        'action_label' => 'Connect remotely',
        'action_url_template' => 'anydesk:{VALUE}',
    ]);
    $second = CustomField::factory()->create([
        'name' => 'Ticket reference',
        'action_enabled' => true,
        'action_label' => 'Open ticket',
        'action_url_template' => 'https://example.test/tickets/{VALUE}',
    ]);

    $asset = Asset::factory()->hasMultipleCustomFields([$first, $second])->create();
    $asset->custom_fill([
        $first->db_column => '1185447308',
        $second->db_column => 'INC-123',
    ]);
    $asset->save();

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk()
        ->assertSee('Connect remotely')
        ->assertSee('Open ticket')
        ->assertSee('href="anydesk:1185447308"', false)
        ->assertSee('href="https://example.test/tickets/INC-123"', false);
});

it('does not render custom field actions on the asset index', function () {
    [$asset] = makeActionAsset();

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.index'))
        ->assertOk()
        ->assertDontSee('Connect to device')
        ->assertDontSee('href="anydesk:1185447308"', false);
});

it('escapes untrusted custom field values in action URLs', function () {
    [$asset] = makeActionAsset(value: '123" onclick="alert(1)');

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk()
        ->assertSee('href="anydesk:123%22%20onclick%3D%22alert%281%29"', false)
        ->assertDontSee('onclick="alert(1)"', false);
});

it('does not render executable javascript action URLs', function () {
    [$asset] = makeActionAsset(['action_url_template' => 'javascript:alert(1)']);

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk()
        ->assertDontSee('href="javascript:alert(1)"', false);
});

it('rejects executable URL schemes containing control characters', function () {
    [$asset] = makeActionAsset([
        'action_url_template' => "java\tscript:alert(1)",
    ]);

    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('hardware.show', $asset))
        ->assertOk()
        ->assertDontSee('href="java	script:alert(1)"', false)
        ->assertDontSee('Connect to device');
});
