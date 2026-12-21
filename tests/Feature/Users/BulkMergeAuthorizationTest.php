<?php

namespace Tests\Feature\Users;

use App\Models\Asset;
use App\Models\User;

/**
 * GHSA-6m4g-wx2c-pvw2: `BulkUsersController::merge()` (POST
 * /users/merge) rewrites the custody of every asset, license,
 * accessory and consumable the merged users hold onto the target,
 * via a direct DB update. Before this fix the only authorization
 * checks were `users.delete` and `canEditAuthFields` on the two
 * users. The reporter's specific attack was an actor with
 * `users.delete` (and no per-item perms) merging a victim into
 * THEMSELVES, which reassigned the victim's assets to the actor.
 *
 * Fix refuses the merge when the acting non-superuser is also the
 * merge target. A richer cross-surface fix (an explicit `offboard`
 * permission unifying the single-delete, bulk-delete, merge, API
 * delete, MCP tool, and user-importer delete paths) is tracked
 * separately. The narrow self-target ban closes the attack without
 * blowing up the HR-shaped `users.delete` role, which still needs
 * to be able to offboard a departing user whose assets go to a
 * named replacement without holding the full per-item checkin /
 * checkout matrix across every item class.
 */
beforeEach(function () {
    $this->sourceUser = User::factory()->create(['first_name' => 'Source', 'last_name' => 'User']);
    $this->targetUser = User::factory()->create(['first_name' => 'Target', 'last_name' => 'User']);
});

function postMergeAs(User $actor, User $source, User $target): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($actor)->post(route('users.merge.save'), [
        'merge_into_id' => $target->id,
        'ids_to_merge' => [$source->id],
        'bulk_actions' => 'merge',
    ]);
}

test('a users.delete holder cannot merge a victim into themselves (the reported attack)', function () {
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'VICTIM-ASSET']);

    $attacker = User::factory()->deleteUsers()->create();

    $response = postMergeAs($attacker, $this->sourceUser, $attacker);

    $response->assertSessionHas('error');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'VICTIM-ASSET',
        'assigned_to' => $this->sourceUser->id,
    ]);
    $this->assertNull($this->sourceUser->fresh()->deleted_at);
});

test('an HR-shaped users.delete holder can merge a source into a third-party target', function () {
    // The common HR offboarding workflow: HR has `users.delete` and
    // needs to merge a departing user into a named replacement. No
    // per-item perms required, matching the single-user delete path
    // which releases items to the pool with only `users.delete`.
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'OFFBOARD-ASSET']);

    $hr = User::factory()->deleteUsers()->create();

    $response = postMergeAs($hr, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'OFFBOARD-ASSET',
        'assigned_to' => $this->targetUser->id,
    ]);
});

test('a superuser can merge a user into themselves (exempt from self-target ban)', function () {
    // Superusers already hold every permission the merge would have
    // required anyway, so the self-target ban is scoped to non-
    // superusers. A superuser might legitimately consolidate a
    // duplicate account into their own in edge-case cleanup work.
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'SUPER-SELF-ASSET']);

    $super = User::factory()->superuser()->create();

    $response = postMergeAs($super, $this->sourceUser, $super);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'SUPER-SELF-ASSET',
        'assigned_to' => $super->id,
    ]);
});

test('a users.delete holder CAN merge an item-less source into themselves', function () {
    // Item-less self-merge is legitimate data consolidation (a
    // scoped admin absorbing a shared-user's pivot memberships into
    // their own account, e.g. the GHSA-83xp-vf89-f9gc test). The
    // ban only fires when the source holds items that would be
    // reassigned onto the actor, which is the specific attack
    // vector GHSA-6m4g described.
    $actor = User::factory()->deleteUsers()->create();

    $response = postMergeAs($actor, $this->sourceUser, $actor);

    $response->assertSessionHas('success');
    $this->assertNotNull($this->sourceUser->fresh()->deleted_at);
});
