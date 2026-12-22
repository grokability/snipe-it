<?php

namespace Tests\Feature\FileUploads;

use App\Enums\FileStorage;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CloneItemImageTest extends TestCase
{
    public function test_accessory_clone_copies_source_image_and_sets_image_attribute(): void
    {
        Storage::fake('public');
        $source = Accessory::factory()->create(['image' => 'source.png']);
        Storage::disk('public')->put(FileStorage::Accessories->publicPath().'source.png', 'fake bytes');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('accessories.store'), [
                'name' => 'cloned accessory',
                'qty' => 1,
                'category_id' => Category::factory()->accessoryKeyboardCategory()->create()->id,
                'use_cloned_image' => '1',
                'clone_image_from_id' => $source->id,
            ]);

        $new = Accessory::where('name', 'cloned accessory')->sole();
        $this->assertStringStartsWith('clone-', $new->image);
        $this->assertStringEndsWith('-source.png', $new->image);
        Storage::disk('public')->assertExists(FileStorage::Accessories->publicPath().$new->image);
    }

    public function test_asset_model_clone_copies_source_image_and_sets_image_attribute(): void
    {
        Storage::fake('public');
        $source = AssetModel::factory()->create(['image' => 'source.png']);
        Storage::disk('public')->put(FileStorage::Models->publicPath().'source.png', 'fake bytes');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('models.store'), [
                'name' => 'cloned model',
                'category_id' => Category::factory()->assetLaptopCategory()->create()->id,
                'manufacturer_id' => Manufacturer::factory()->create()->id,
                'use_cloned_image' => '1',
                'clone_image_from_id' => $source->id,
            ]);

        $new = AssetModel::where('name', 'cloned model')->sole();
        $this->assertStringStartsWith('clone-', $new->image);
        $this->assertStringEndsWith('-source.png', $new->image);
        Storage::disk('public')->assertExists(FileStorage::Models->publicPath().$new->image);
    }

    public function test_asset_clone_copies_source_image_and_sets_image_attribute(): void
    {
        Storage::fake('public');
        $source = Asset::factory()->create(['image' => 'source.png']);
        Storage::disk('public')->put(FileStorage::Assets->publicPath().'source.png', 'fake bytes');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.store'), [
                'asset_tags' => ['1' => 'CLONED-001'],
                'model_id' => AssetModel::factory()->create()->id,
                'status_id' => Statuslabel::factory()->readyToDeploy()->create()->id,
                'use_cloned_image' => '1',
                'clone_image_from_id' => $source->id,
            ]);

        $new = Asset::where('asset_tag', 'CLONED-001')->sole();
        $this->assertStringStartsWith('clone-', $new->image);
        $this->assertStringEndsWith('-source.png', $new->image);
        Storage::disk('public')->assertExists(FileStorage::Assets->publicPath().$new->image);
    }

    public function test_component_clone_copies_source_image_and_sets_image_attribute(): void
    {
        Storage::fake('public');
        $source = Component::factory()->create(['image' => 'source.png']);
        Storage::disk('public')->put(FileStorage::Components->publicPath().'source.png', 'fake bytes');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('components.store'), [
                'name' => 'cloned component',
                'qty' => 1,
                'category_id' => Category::factory()->componentRamCategory()->create()->id,
                'use_cloned_image' => '1',
                'clone_image_from_id' => $source->id,
            ]);

        $new = Component::where('name', 'cloned component')->sole();
        $this->assertStringStartsWith('clone-', $new->image);
        $this->assertStringEndsWith('-source.png', $new->image);
        Storage::disk('public')->assertExists(FileStorage::Components->publicPath().$new->image);
    }

    public function test_consumable_clone_copies_source_image_and_sets_image_attribute(): void
    {
        Storage::fake('public');
        $source = Consumable::factory()->create(['image' => 'source.png']);
        Storage::disk('public')->put(FileStorage::Consumables->publicPath().'source.png', 'fake bytes');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('consumables.store'), [
                'name' => 'cloned consumable',
                'qty' => 1,
                'category_id' => Category::factory()->consumablePaperCategory()->create()->id,
                'use_cloned_image' => '1',
                'clone_image_from_id' => $source->id,
            ]);

        $new = Consumable::where('name', 'cloned consumable')->sole();
        $this->assertStringStartsWith('clone-', $new->image);
        $this->assertStringEndsWith('-source.png', $new->image);
        Storage::disk('public')->assertExists(FileStorage::Consumables->publicPath().$new->image);
    }

    public function test_location_clone_copies_source_image_and_sets_image_attribute(): void
    {
        Storage::fake('public');
        $source = Location::factory()->create(['image' => 'source.png']);
        Storage::disk('public')->put(FileStorage::Locations->publicPath().'source.png', 'fake bytes');

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('locations.store'), [
                'name' => 'cloned location',
                'use_cloned_image' => '1',
                'clone_image_from_id' => $source->id,
            ]);

        $new = Location::where('name', 'cloned location')->sole();
        $this->assertStringStartsWith('clone-', $new->image);
        $this->assertStringEndsWith('-source.png', $new->image);
        Storage::disk('public')->assertExists(FileStorage::Locations->publicPath().$new->image);
    }

    public function test_cloned_image_not_recorded_on_model_when_source_file_missing(): void
    {
        // Covers CWE-754 retrofit. Storage::copy returns false (non-throwing default)
        // when the source file is absent. The target row must not record a filename
        // that doesn't exist on the public disk. Uses Component as the representative
        // for the shared handler shape, the other five handlers share this guard.
        Storage::fake('public');
        $source = Component::factory()->create(['image' => 'source.png']);
        // Deliberately NOT seeding the source file onto the fake disk.

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('components.store'), [
                'name' => 'cloned component',
                'qty' => 1,
                'category_id' => Category::factory()->componentRamCategory()->create()->id,
                'use_cloned_image' => '1',
                'clone_image_from_id' => $source->id,
            ]);

        $new = Component::where('name', 'cloned component')->sole();
        $this->assertNull($new->image, 'image must stay null when the copy failed');
    }

    public function test_use_cloned_image_without_matching_source_permission_is_denied(): void
    {
        // The use_cloned_image branch authorizes 'clone' on the SOURCE entity before
        // copying, so a user who can create a Component but can't clone a Component
        // in another company cannot grab that company's image.
        Storage::fake('public');
        $company = Company::factory()->create();
        $source = Component::factory()->create(['company_id' => $company->id, 'image' => 'secret.png']);
        Storage::disk('public')->put(FileStorage::Components->publicPath().'secret.png', 'secret bytes');
        $this->settings->enableMultipleFullCompanySupport();

        $attacker = User::factory()->editComponents()->create();

        $this->actingAs($attacker)
            ->post(route('components.store'), [
                'name' => 'cloned component',
                'qty' => 1,
                'category_id' => Category::factory()->componentRamCategory()->create()->id,
                'use_cloned_image' => '1',
                'clone_image_from_id' => $source->id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('components', ['name' => 'cloned component']);
    }
}
