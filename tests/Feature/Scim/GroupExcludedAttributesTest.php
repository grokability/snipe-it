<?php

use App\Models\Group;
use App\Models\User;
use Laravel\Passport\Passport;

test('group response omits members when excluded', function () {
    Passport::actingAs(User::factory()->superuser()->create());

    $group = Group::factory()->create();
    $group->users()->attach(User::factory()->create()->id);

    $response = $this->getJson('/scim/v2/Groups/'.$group->id.'?excludedAttributes=members');

    $response->assertOk();
    $response->assertJsonMissingPath('members');
    expect($response->json('displayName'))->toBe($group->name);
});

test('group response still lists members by default', function () {
    Passport::actingAs(User::factory()->superuser()->create());

    $group = Group::factory()->create();
    $user = User::factory()->create();
    $group->users()->attach($user->id);

    $response = $this->getJson('/scim/v2/Groups/'.$group->id);

    $response->assertOk();
    expect($response->json('members.0.value'))->toBe((string) $user->id);
});
