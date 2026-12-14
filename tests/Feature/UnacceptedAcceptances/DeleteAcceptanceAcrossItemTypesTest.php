<?php

namespace Tests\Feature\UnacceptedAcceptances;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\User;
use Tests\TestCase;

/**
 * The delete endpoint must resolve the acceptance through the same
 * visibility filter the list endpoint uses, so an actor whose only
 * checkout grant is for one item type cannot delete acceptances for
 * item types they cannot otherwise see.
 */
class DeleteAcceptanceAcrossItemTypesTest extends TestCase
{
    public function test_accessories_only_actor_cannot_delete_asset_acceptance(): void
    {
        $asset = Asset::factory()->create();
        $assignee = User::factory()->create();
        $acceptance = CheckoutAcceptance::factory()
            ->pending()
            ->for($asset, 'checkoutable')
            ->for($assignee, 'assignedTo')
            ->create();

        $actor = User::factory()->viewAccessories()->checkoutAccessories()->create();

        $this->actingAs($actor)
            ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
            ->assertRedirect(route('unaccepted-acceptances.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('checkout_acceptances', [
            'id' => $acceptance->id,
            'deleted_at' => null,
        ]);
    }

    public function test_accessories_only_actor_can_delete_accessory_acceptance(): void
    {
        $accessory = Accessory::factory()->create();
        $assignee = User::factory()->create();
        $acceptance = CheckoutAcceptance::factory()
            ->pending()
            ->for($accessory, 'checkoutable')
            ->for($assignee, 'assignedTo')
            ->create();

        $actor = User::factory()->viewAccessories()->checkoutAccessories()->create();

        $this->actingAs($actor)
            ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
            ->assertRedirect(route('unaccepted-acceptances.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('checkout_acceptances', ['id' => $acceptance->id]);
    }

    public function test_superuser_can_delete_any_acceptance(): void
    {
        $asset = Asset::factory()->create();
        $assignee = User::factory()->create();
        $acceptance = CheckoutAcceptance::factory()
            ->pending()
            ->for($asset, 'checkoutable')
            ->for($assignee, 'assignedTo')
            ->create();

        $this->actingAs(User::factory()->superuser()->create())
            ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
            ->assertRedirect(route('unaccepted-acceptances.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('checkout_acceptances', ['id' => $acceptance->id]);
    }
}
