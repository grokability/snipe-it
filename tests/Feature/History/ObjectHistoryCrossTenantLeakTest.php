<?php

namespace Tests\Feature\History;

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use Tests\TestCase;

/**
 * The per-object history endpoints (`GET /api/v1/users/{id}/history` and
 * `GET /api/v1/locations/{id}/history`) used `withoutGlobalScope` on
 * the whole polymorphic action_logs query, which meant action_log rows
 * about company B assets leaked into a company A user's view of a
 * shared user or shared location target.
 */
class ObjectHistoryCrossTenantLeakTest extends TestCase
{
    public function test_user_history_does_not_leak_cross_company_target_rows(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $sharedUser = User::factory()->create();
        $companyA->users()->attach($sharedUser);
        $companyB->users()->attach($sharedUser);

        $assetInB = Asset::factory()->for($companyB)->create();
        $actorInB = $companyB->users()->save(User::factory()->make());

        $this->actingAs($actorInB);
        Actionlog::create([
            'item_type' => Asset::class,
            'item_id' => $assetInB->id,
            'target_type' => User::class,
            'target_id' => $sharedUser->id,
            'created_by' => $actorInB->id,
            'action_type' => 'checkout',
            'note' => 'SECRET-B-should-not-leak',
            'company_id' => $companyB->id,
        ]);

        $actorInA = $companyA->users()->save(User::factory()->viewUsers()->make());

        $rows = $this->actingAsForApi($actorInA)
            ->getJson(route('api.users.history', $sharedUser->id))
            ->assertOk()
            ->json('rows');

        $notes = collect($rows ?? [])->pluck('note')->filter()->all();

        $this->assertNotContains(
            'SECRET-B-should-not-leak',
            $notes,
            'User history must not surface action_log rows about cross-company items, even when the target is a user who shares both companies.',
        );
    }

    public function test_location_history_does_not_leak_cross_company_target_rows(): void
    {
        // Shared-location setup: scope_locations_fmcs = 0 (default)
        // so locations are not company-scoped. actorInA can see the
        // location, but the action_log rows written against it for
        // companyB assets must still be filtered by the item's company.
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $sharedLocation = Location::factory()->for($companyA)->create();

        $assetInB = Asset::factory()->for($companyB)->create();
        $actorInB = $companyB->users()->save(User::factory()->make());

        $this->actingAs($actorInB);
        Actionlog::create([
            'item_type' => Asset::class,
            'item_id' => $assetInB->id,
            'target_type' => Location::class,
            'target_id' => $sharedLocation->id,
            'created_by' => $actorInB->id,
            'action_type' => 'checkout',
            'note' => 'SECRET-B-location-leak',
            'company_id' => $companyB->id,
        ]);

        $actorInA = $companyA->users()->save(User::factory()->viewLocations()->make());

        $rows = $this->actingAsForApi($actorInA)
            ->getJson(route('api.locations.history', $sharedLocation->id))
            ->assertOk()
            ->json('rows');

        $notes = collect($rows ?? [])->pluck('note')->filter()->all();

        $this->assertNotContains(
            'SECRET-B-location-leak',
            $notes,
            'Location history must not surface action_log rows about cross-company items, even when the target is a shared location.',
        );
    }

    public function test_user_history_still_shows_own_company_rows(): void
    {
        // Positive-control regression: the fix must not accidentally
        // hide same-company rows the viewer is supposed to see.
        $this->settings->enableMultipleFullCompanySupport();

        $companyA = Company::factory()->create();
        $sharedUser = User::factory()->create();
        $companyA->users()->attach($sharedUser);

        $assetInA = Asset::factory()->for($companyA)->create();
        $actorInA = $companyA->users()->save(User::factory()->viewUsers()->make());

        $this->actingAs($actorInA);
        Actionlog::create([
            'item_type' => Asset::class,
            'item_id' => $assetInA->id,
            'target_type' => User::class,
            'target_id' => $sharedUser->id,
            'created_by' => $actorInA->id,
            'action_type' => 'checkout',
            'note' => 'same-company-visible',
            'company_id' => $companyA->id,
        ]);

        $rows = $this->actingAsForApi($actorInA)
            ->getJson(route('api.users.history', $sharedUser->id))
            ->assertOk()
            ->json('rows');

        $notes = collect($rows ?? [])->pluck('note')->filter()->all();

        $this->assertContains(
            'same-company-visible',
            $notes,
            'Same-company history must remain visible after the fix.',
        );
    }
}
