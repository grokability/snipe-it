<?php

use App\Models\User;
use Laravel\Passport\Passport;

test('patch updates work address street via sub attribute path', function () {
    Passport::actingAs(User::factory()->superuser()->create());
    $target = User::factory()->create([
        'address' => '123 Old Street',
        'city' => 'Portland',
    ]);

    $response = $this->patchJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'],
        'Operations' => [
            [
                'op' => 'replace',
                'path' => 'addresses[type eq "work"].streetAddress',
                'value' => '456 New Avenue',
            ],
        ],
    ]);

    $response->assertStatus(200);
    $target->refresh();
    expect($target->address)->toBe('456 New Avenue');
    expect($target->city)->toBe('Portland', 'Only streetAddress was in the op; city must stay unchanged.');
});

test('patch updates every work address sub attribute in a single request', function () {
    // Reported case: Entra ID sends one PATCH with a separate op
    // per sub-attribute.
    Passport::actingAs(User::factory()->superuser()->create());
    $target = User::factory()->create([
        'address' => null,
        'city' => null,
        'state' => null,
        'zip' => null,
        'country' => null,
    ]);

    $response = $this->patchJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'],
        'Operations' => [
            ['op' => 'replace', 'path' => 'addresses[type eq "work"].streetAddress', 'value' => '1 Infinite Loop'],
            ['op' => 'replace', 'path' => 'addresses[type eq "work"].locality', 'value' => 'Cupertino'],
            ['op' => 'replace', 'path' => 'addresses[type eq "work"].region', 'value' => 'CA'],
            ['op' => 'replace', 'path' => 'addresses[type eq "work"].postalCode', 'value' => '95014'],
            ['op' => 'replace', 'path' => 'addresses[type eq "work"].country', 'value' => 'US'],
        ],
    ]);

    $response->assertStatus(200);
    $target->refresh();
    expect($target->address)->toBe('1 Infinite Loop');
    expect($target->city)->toBe('Cupertino');
    expect($target->state)->toBe('CA');
    expect($target->zip)->toBe('95014');
    expect($target->country)->toBe('US');
});

test('patch add work address sub attribute sets a previously null field', function () {
    Passport::actingAs(User::factory()->superuser()->create());
    $target = User::factory()->create(['city' => null]);

    $response = $this->patchJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'],
        'Operations' => [
            [
                'op' => 'add',
                'path' => 'addresses[type eq "work"].locality',
                'value' => 'Boston',
            ],
        ],
    ]);

    $response->assertStatus(200);
    $target->refresh();
    expect($target->city)->toBe('Boston');
});
