<?php

use App\Models\Department;
use App\Models\User;
use Laravel\Passport\Passport;

/**
 * Regression for a Rollbar 500 on /scim/v2/Users/{id}:
 *
 *   TypeError Illuminate\Database\Grammar::parameterize():
 *   Argument #1 ($values) must be of type array, string given
 *   at MappedTable::replace (SnipeSCIMConfig.php:293)
 *
 * MappedTable is a leaf attribute for the User schema's `department`
 * and `location` fields — both scalar-mapped foreign relations.
 * SCIM clients (Entra, Okta in some configurations) send those as
 * complex objects: {"department": {"value": "Engineering"}} or
 * {"department": {"displayName": "Engineering"}}. The parent
 * SnipeRootComplex router also wraps sub-attribute values into an
 * array on the descent. Either way, MappedTable was receiving an
 * array in a code path that unconditionally passed it to
 * firstOrCreate() as a WHERE value — triggering the Grammar TypeError.
 *
 * The fix coerces array inputs to their SCIM-standard scalar leaf
 * (`value` / `displayName`, then any first scalar) before hitting
 * firstOrCreate.
 */
test('put with department as complex value object does not crash', function () {
    Passport::actingAs(User::factory()->superuser()->create());
    $target = User::factory()->create();

    $response = $this->putJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User'],
        'userName' => $target->username,
        'department' => ['value' => 'Engineering'],
    ]);

    $response->assertStatus(200);
    $this->assertDatabaseHas('departments', ['name' => 'Engineering']);
    $target->refresh();
    expect($target->department->name)->toBe('Engineering');
});

test('put with department as display name object does not crash', function () {
    Passport::actingAs(User::factory()->superuser()->create());
    $target = User::factory()->create();

    $response = $this->putJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User'],
        'userName' => $target->username,
        'department' => ['displayName' => 'Product'],
    ]);

    $response->assertStatus(200);
    $target->refresh();
    expect($target->department->name)->toBe('Product');
});

test('put with location as complex value object does not crash', function () {
    Passport::actingAs(User::factory()->superuser()->create());
    $target = User::factory()->create();

    $response = $this->putJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User'],
        'userName' => $target->username,
        'location' => ['value' => 'HQ'],
    ]);

    $response->assertStatus(200);
    $this->assertDatabaseHas('locations', ['name' => 'HQ']);
    $target->refresh();
    expect($target->location->name)->toBe('HQ');
});

test('put with scalar department still works', function () {
    // Non-regression guard: the historical scalar shape must
    // continue to work unchanged.
    Passport::actingAs(User::factory()->superuser()->create());
    $target = User::factory()->create();

    $response = $this->putJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User'],
        'userName' => $target->username,
        'department' => 'Support',
    ]);

    $response->assertStatus(200);
    $target->refresh();
    expect($target->department->name)->toBe('Support');
});

test('patch replace with complex department value does not crash', function () {
    // PATCH shape from Entra / Okta: op=replace, no top-level
    // path, complex value under the attribute key.
    Passport::actingAs(User::factory()->superuser()->create());
    $target = User::factory()->create();

    $response = $this->patchJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'],
        'Operations' => [
            [
                'op' => 'replace',
                'value' => [
                    'department' => ['value' => 'Finance'],
                ],
            ],
        ],
    ]);

    $response->assertStatus(200);
    $target->refresh();
    expect($target->department->name)->toBe('Finance');
});

test('put with empty complex department object nulls relationship', function () {
    // Clients sometimes send {} to clear a relationship. The
    // coercion falls through to null, which the caller uses to
    // null the foreign-key column. No crash, no orphan row.
    Passport::actingAs(User::factory()->superuser()->create());
    $existingDepartment = Department::factory()->create();
    $target = User::factory()->create(['department_id' => $existingDepartment->id]);

    $response = $this->putJson('/scim/v2/Users/'.$target->id, [
        'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User'],
        'userName' => $target->username,
        'department' => new \stdClass, // empty object → [] on decode
    ]);

    $response->assertStatus(200);
    $target->refresh();
    expect($target->department_id)->toBeNull();
});
