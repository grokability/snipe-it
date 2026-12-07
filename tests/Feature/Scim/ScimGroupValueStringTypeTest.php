<?php

use App\Models\Group;
use App\Models\User;
use Laravel\Passport\Passport;

/**
 * RFC 7643 §4.1.2 defines the `value` sub-attribute of SCIM multi-valued
 * complex types as a string. Strict clients (authentik, Okta in some
 * modes) reject the integer form. These regression tests pin both
 * directions. Users resource's groups[].value and Groups resource's
 * members[].value must both serialize as strings, since a sibling fix
 * on only one direction leaves the other as a silent integration-breaker
 * for the next client that validates the response shape.
 *
 * Groups.members[].value regression: #19996 / PR #20005.
 * Users.groups[].value regression: #20006.
 */
test('users resource returns groups value as string', function () {
    Passport::actingAs(User::factory()->superuser()->create());

    $group = Group::factory()->create();
    $user = User::factory()->create();
    $user->groups()->attach($group->id);

    $response = $this->getJson('/scim/v2/Users/'.$user->id);

    $response->assertStatus(200);

    $groups = $response->json('groups');
    expect($groups)->not->toBeEmpty('User should list at least one group.');
    expect($groups[0]['value'])->toBeString('groups[].value must be a string per RFC 7643.');
    expect($groups[0]['value'])->toBe((string) $group->id);
});

test('groups resource returns members value as string', function () {
    Passport::actingAs(User::factory()->superuser()->create());

    $group = Group::factory()->create();
    $user = User::factory()->create();
    $group->users()->attach($user->id);

    $response = $this->getJson('/scim/v2/Groups/'.$group->id);

    $response->assertStatus(200);

    $members = $response->json('members');
    expect($members)->not->toBeEmpty('Group should list at least one member.');
    expect($members[0]['value'])->toBeString('members[].value must be a string per RFC 7643.');
    expect($members[0]['value'])->toBe((string) $user->id);
});
