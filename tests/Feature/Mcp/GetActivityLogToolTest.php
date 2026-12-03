<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\GetActivityLogTool;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\TestCase;

class GetActivityLogToolTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->superuser()->create());
    }

    private function handle(array $args = []): ResponseFactory
    {
        return (new GetActivityLogTool)->handle(new Request($args));
    }

    public function test_returns_activity_log()
    {
        $asset = Asset::factory()->laptopZenbook()->create();
        $log = new Actionlog;
        $log->item_type = Asset::class;
        $log->item_id = $asset->id;
        $log->action_type = 'update';
        $log->target_id = auth()->id();
        $log->save();

        $content = $this->handle()->getStructuredContent();

        $this->assertArrayHasKey('activity', $content);
        $this->assertArrayHasKey('total', $content);
        $this->assertGreaterThanOrEqual(1, $content['total']);
    }

    public function test_filters_by_action_type()
    {
        $asset = Asset::factory()->laptopZenbook()->create();
        $log = new Actionlog;
        $log->item_type = Asset::class;
        $log->item_id = $asset->id;
        $log->action_type = 'checkout';
        $log->target_id = auth()->id();
        $log->save();

        $content = $this->handle(['action_type' => 'checkout'])->getStructuredContent();

        $this->assertGreaterThanOrEqual(1, $content['total']);
        foreach ($content['activity'] as $entry) {
            $this->assertEquals('checkout', $entry['action_type']);
        }
    }

    public function test_filters_by_item_id()
    {
        $asset = Asset::factory()->laptopZenbook()->create();
        $log = new Actionlog;
        $log->item_type = Asset::class;
        $log->item_id = $asset->id;
        $log->action_type = 'update';
        $log->target_id = auth()->id();
        $log->save();

        $content = $this->handle([
            'item_id' => $asset->id,
            'item_type' => Asset::class,
        ])->getStructuredContent();

        $this->assertGreaterThanOrEqual(1, $content['total']);
        foreach ($content['activity'] as $entry) {
            $this->assertEquals($asset->id, $entry['item_id']);
        }
    }

    public function test_filters_by_user_id_against_the_actor()
    {
        $actor = User::factory()->create();
        $otherActor = User::factory()->create();
        $asset = Asset::factory()->laptopZenbook()->create();

        $log = new Actionlog;
        $log->item_type = Asset::class;
        $log->item_id = $asset->id;
        $log->action_type = 'update';
        $log->created_by = $actor->id;
        $log->target_id = auth()->id();
        $log->save();

        $otherLog = new Actionlog;
        $otherLog->item_type = Asset::class;
        $otherLog->item_id = $asset->id;
        $otherLog->action_type = 'update';
        $otherLog->created_by = $otherActor->id;
        $otherLog->target_id = auth()->id();
        $otherLog->save();

        $content = $this->handle(['user_id' => $actor->id])->getStructuredContent();

        $this->assertGreaterThanOrEqual(1, $content['total']);
        foreach ($content['activity'] as $entry) {
            $this->assertSame($actor->id, $entry['user_id']);
            $this->assertSame($actor->username, $entry['user']);
        }
    }

    public function test_user_without_activity_view_or_type_view_gets_empty_feed()
    {
        // Mirrors Api\DashboardController::activity: callers without
        // activity.view AND without any type-level view permission
        // get an empty feed, not a hard error. The dashboard treats
        // this the same way.
        $this->actingAs(User::factory()->create());

        $content = $this->handle()->getStructuredContent();

        $this->assertSame(0, $content['total']);
        $this->assertSame([], $content['activity']);
    }
}
