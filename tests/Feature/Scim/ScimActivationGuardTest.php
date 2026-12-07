<?php

use App\Models\User;
use Laravel\Passport\Passport;

/**
 * Regression coverage for the SCIM middleware gap reported against the
 * fix for CVE-2026-86762. That fix added `CheckUserIsActivated` to the
 * regular `api` middleware group, but the SCIM 2.0 routes
 * (`routes/scim.php`) are registered with their own middleware chain
 * and were not updated at the time. A deactivated superadmin's PAT
 * continued to work against SCIM endpoints, and
 * `PATCH /scim/v2/Users/{id}` with `active: true` would silently
 * restore the deactivated account.
 *
 * Reported by (among others) catAnie, manus-pi, manus-use, rajivraj.
 */
test('deactivated user cannot read scim users endpoint', function () {
    $user = User::factory()->superuser()->create(['activated' => 0]);
    Passport::actingAs($user);

    $this->getJson('/scim/v2/Users/'.$user->id)
        ->assertStatus(401);
});

test('deactivated user cannot patch their own active flag back to true', function () {
    // The specific exploit shape: deactivated superadmin uses their
    // PAT to flip `active: true` on their own SCIM user record,
    // reactivating themselves and defeating offboarding.
    $user = User::factory()->superuser()->create(['activated' => 0]);
    Passport::actingAs($user);

    $this->patchJson('/scim/v2/Users/'.$user->id, [
        'schemas' => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'],
        'Operations' => [
            ['op' => 'replace', 'path' => 'active', 'value' => true],
        ],
    ])->assertStatus(401);

    expect((int) $user->fresh()->activated)->toBe(0, 'Deactivated user must not be able to re-activate themselves via SCIM.');
});

test('deactivated user cannot read scim me endpoint', function () {
    $user = User::factory()->superuser()->create(['activated' => 0]);
    Passport::actingAs($user);

    $this->getJson('/scim/v2/Me')
        ->assertStatus(401);
});

test('activated superadmin still passes the scim guard', function () {
    // Baseline: the activation gate must not break legitimate SCIM
    // usage. An activated superadmin's PAT should continue to work
    // against SCIM endpoints exactly as before.
    $user = User::factory()->superuser()->create(['activated' => 1]);
    Passport::actingAs($user);

    $this->getJson('/scim/v2/Users/'.$user->id)
        ->assertOk();
});
