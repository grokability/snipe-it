<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\TransferAssetsTool;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\TestCase;

/**
 * The transfer tool's dry-run preview must honor the same resource-class
 * view gates that the web `UserItemTransferController::show` enforces.
 * A caller with transfer authority on assets but denied view on
 * accessories or licenses must not receive accessory or license
 * metadata through the preview.
 */
class TransferAssetsToolSectionGatingTest extends TestCase
{
    private function handle(array $args): ResponseFactory
    {
        return resolve(TransferAssetsTool::class)->handle(new Request($args));
    }

    private function seedFromUserWithEveryResource(User $from): array
    {
        $asset = Asset::factory()->assignedToUser($from)->create([
            'name' => 'ASSET-MARKER',
            'asset_tag' => 'TAG-MARKER',
        ]);

        $accessory = Accessory::factory()->create(['name' => 'ACCESSORY-MARKER']);
        AccessoryCheckout::factory()->create([
            'accessory_id' => $accessory->id,
            'assigned_type' => User::class,
            'assigned_to' => $from->id,
        ]);

        $license = License::factory()->create(['name' => 'LICENSE-MARKER', 'reassignable' => true]);
        LicenseSeat::factory()->create([
            'license_id' => $license->id,
            'assigned_to' => $from->id,
        ]);

        return ['asset' => $asset, 'accessory' => $accessory, 'license' => $license];
    }

    public function test_caller_without_any_resource_authority_sees_every_section_empty(): void
    {
        $from = User::factory()->create(['username' => 'leaver']);
        $to = User::factory()->create(['username' => 'receiver']);
        $this->seedFromUserWithEveryResource($from);

        $actor = User::factory()->viewUsers()->create();
        $this->actingAs($actor);

        $content = $this->handle(['from_username' => 'leaver', 'to_username' => 'receiver'])
            ->getStructuredContent();

        $this->assertSame([], $content['preview']['assets_to_transfer']);
        $this->assertSame([], $content['preview']['accessory_checkouts_to_transfer']);
        $this->assertSame([], $content['preview']['license_seats_to_transfer']);
        $this->assertStringNotContainsString('ASSET-MARKER', json_encode($content));
        $this->assertStringNotContainsString('ACCESSORY-MARKER', json_encode($content));
        $this->assertStringNotContainsString('LICENSE-MARKER', json_encode($content));
    }

    public function test_accessory_section_omitted_when_caller_lacks_accessory_view(): void
    {
        $from = User::factory()->create(['username' => 'leaver']);
        $to = User::factory()->create(['username' => 'receiver']);
        $this->seedFromUserWithEveryResource($from);

        $actor = User::factory()
            ->viewUsers()
            ->checkinAssets()
            ->checkoutAssets()
            ->viewLicenses()
            ->create();
        $this->actingAs($actor);

        $content = $this->handle(['from_username' => 'leaver', 'to_username' => 'receiver'])
            ->getStructuredContent();

        $this->assertNotEmpty($content['preview']['assets_to_transfer']);
        $this->assertSame([], $content['preview']['accessory_checkouts_to_transfer']);
        $this->assertNotEmpty($content['preview']['license_seats_to_transfer']);
        $this->assertStringNotContainsString('ACCESSORY-MARKER', json_encode($content));
    }

    public function test_license_section_omitted_when_caller_lacks_license_view(): void
    {
        $from = User::factory()->create(['username' => 'leaver']);
        $to = User::factory()->create(['username' => 'receiver']);
        $this->seedFromUserWithEveryResource($from);

        $actor = User::factory()
            ->viewUsers()
            ->checkinAssets()
            ->checkoutAssets()
            ->viewAccessories()
            ->create();
        $this->actingAs($actor);

        $content = $this->handle(['from_username' => 'leaver', 'to_username' => 'receiver'])
            ->getStructuredContent();

        $this->assertNotEmpty($content['preview']['assets_to_transfer']);
        $this->assertNotEmpty($content['preview']['accessory_checkouts_to_transfer']);
        $this->assertSame([], $content['preview']['license_seats_to_transfer']);
        $this->assertStringNotContainsString('LICENSE-MARKER', json_encode($content));
    }
}
