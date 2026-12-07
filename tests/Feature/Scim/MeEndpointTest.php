<?php

use App\Models\User;
use Laravel\Passport\Passport;

test('scim me returns the authenticated user', function () {
    $me = User::factory()->superuser()->create([
        'email' => 'me@example.com',
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
    ]);
    Passport::actingAs($me);

    $response = $this->getJson('/scim/v2/Me')->assertOk();
    expect($response->json('id'))->toBe((string) $me->id);

    expect($response->json('emails.0.value'))->toBe('me@example.com');
});

test('scim me matches users endpoint for same subject', function () {
    $me = User::factory()->superuser()->create();
    Passport::actingAs($me);

    $meBody = $this->getJson('/scim/v2/Me')->assertOk()->json();
    $userBody = $this->getJson('/scim/v2/Users/'.$me->id)->assertOk()->json();

    expect($meBody['id'])->toBe($userBody['id']);
    expect($meBody['userName'] ?? null)->toBe($userBody['userName'] ?? null);
});
