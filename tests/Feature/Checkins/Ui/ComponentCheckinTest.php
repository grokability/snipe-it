<?php

namespace Tests\Feature\Checkins\Ui;

use App\Models\Actionlog;
use App\Models\Component;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class ComponentCheckinTest extends TestCase
{
    public function test_checking_in_component_requires_correct_permission()
    {
        $component = Component::factory()->checkedOutToAsset()->create();

        $componentAsset = DB::table('components_assets')->where('component_id', $component->id)->first();

        $this->actingAs(User::factory()->create())
            ->post(route('components.checkin.store', $componentAsset->id))
            ->assertForbidden();
    }

    public function test_page_renders()
    {
        $component = Component::factory()->checkedOutToAsset()->create();

        $componentAsset = DB::table('components_assets')->where('component_id', $component->id)->first();

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('components.checkin.show', $componentAsset->id))
            ->assertOk();
    }

    public function test_component_checkin_page_post_is_redirected_if_redirect_selection_is_index()
    {
        $component = Component::factory()->checkedOutToAsset()->create();

        $componentAsset = DB::table('components_assets')->where('component_id', $component->id)->first();

        $this->actingAs(User::factory()->admin()->create())
            ->from(route('components.index'))
            ->post(route('components.checkin.store', [
                'componentID' => $componentAsset->id,
            ]), [
                'redirect_option' => 'index',
                'checkin_qty' => 1,
            ])
            ->assertStatus(302)
            ->assertRedirect(route('components.index'));
        $this->assertHasTheseActionLogs($component, ['create', 'checkin from']);
    }

    public function test_component_checkin_page_post_is_redirected_if_redirect_selection_is_item()
    {
        $component = Component::factory()->checkedOutToAsset()->create();

        $componentAsset = DB::table('components_assets')->where('component_id', $component->id)->first();

        $this->actingAs(User::factory()->admin()->create())
            ->from(route('components.index'))
            ->post(route('components.checkin.store', [
                'componentID' => $componentAsset->id,
            ]), [
                'redirect_option' => 'item',
                'checkin_qty' => 1,
            ])
            ->assertStatus(302)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('components.show', $component));
        $this->assertHasTheseActionLogs($component, ['create', 'checkin from']);

    }

    public function test_log_failure_rolls_back_the_checkin(): void
    {
        $component = Component::factory()->checkedOutToAsset()->create();
        $checkout = DB::table('components_assets')->where('component_id', $component->id)->first();
        $this->actingAs(User::factory()->superuser()->create());
        Event::fake([\App\Events\CheckoutableCheckedIn::class]);
        Actionlog::saving(function (Actionlog $log): void {
            if ($log->action_type === 'checkin from') {
                throw new RuntimeException('Checkin log failed.');
            }
        });
        $this->withoutExceptionHandling();

        try {
            $this->post(route('components.checkin.store', $checkout->id), ['checkin_qty' => 1]);
            $this->fail('The log failure must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Checkin log failed.', $exception->getMessage());
        }

        $this->assertDatabaseHas('components_assets', ['id' => $checkout->id, 'assigned_qty' => $checkout->assigned_qty]);
        Event::assertNotDispatched(\App\Events\CheckoutableCheckedIn::class);
    }
}
