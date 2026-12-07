<?php

use App\Models\Actionlog;
use App\Models\Location;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('permission required to store location', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('locations.store'), [
            'name' => 'Test Location',
        ])
        ->assertStatus(403)
        ->assertForbidden();
});

test('page renders', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.edit', Location::factory()->create()))
        ->assertOk();
});

test('edit page ships manager select and submit controls', function () {
    // Regression guard for the manager picker + submit controls on
    // the location edit page. The select id is derived from the
    // component's `name` prop, so a manager picker with
    // name="manager_id" gets id="manager_id_select" and the
    // "+ New user" quick-create modal targets that id via
    // data-select. The bottom cancel/save controls come from
    // <x-box.footer /> which <x-box> renders when its parent
    // <x-form> exposes a route.
    $manager = User::factory()->create();
    $location = Location::factory()->create(['manager_id' => $manager->id]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.edit', $location))
        ->assertOk();

    $response->assertSee('id="manager_id_select"', false);
    $response->assertSee('name="manager_id"', false);
    $response->assertSee('value="'.$manager->id.'"', false);
    $response->assertSee('id="submit_button"', false);
});

test('user can edit locations', function () {
    $location = Location::factory()->create(['name' => 'Test Location']);
    expect(Location::where('name', 'Test Location')->exists())->toBeTrue();

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->put(route('locations.update', ['location' => $location]), [
            'name' => 'Test Location Edited',
            'notes' => 'Test Note Edited',
        ])
        ->assertStatus(302)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('locations.index'));

    $this->followRedirects($response)->assertSee('Success');
    expect(Location::where('name', 'Test Location Edited')->where('notes', 'Test Note Edited')->exists())->toBeTrue();
});

test('user cannot edit locations to make them their own parent', function () {
    $location = Location::factory()->create();

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('locations.edit', $location))
        ->put(route('locations.update', $location), [
            'name' => 'Test Location',
            'parent_id' => $location->id,
        ])
        ->assertRedirect(route('locations.edit', ['location' => $location]));

    $this->followRedirects($response)->assertSee(trans('general.error'));
    expect(Location::where('name', 'Test Location')->exists())->toBeFalse();
});

test('user cannot edit locations with invalid parent', function () {
    $location = Location::factory()->create();
    $response = $this->actingAs(User::factory()->superuser()->create())
        ->from(route('locations.edit', $location))
        ->put(route('locations.update', ['location' => $location]), [
            'name' => 'Test Location',
            'parent_id' => '100000000',
        ])
        ->assertRedirect(route('locations.edit', ['location' => $location->id]));

    $this->followRedirects($response)->assertSee(trans('general.error'));
    expect(Location::where('name', 'Test Location')->exists())->toBeFalse();
});

test('file is uploaded and logged', function () {
    $location = Location::factory()->create();
    Storage::fake('local');
    $file = UploadedFile::fake()->image('file.jpg', 100, 100)->size(100);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('ui.files.store', ['object_type' => 'locations', 'id' => $location->id]), [
            'file' => [$file],
            'notes' => 'Test Upload',
        ])
        ->assertStatus(302)
        ->assertSessionHasNoErrors();

    $location->refresh();

    $logentry = Actionlog::where('item_type', Location::class)
        ->where('item_id', $location->id)
        ->where('action_type', 'uploaded')
        ->first();

    expect(Actionlog::where('item_type', Location::class)->where('item_id', $location->id)->where('filename', $logentry->filename)->exists())->toBeTrue();

    // Assert the file was stored...
    // This doesn't work with the way we handle files :( Should try to fix this.
    // Storage::disk('local')->assertExists($logentry->filename);
});

test('edit page includes parent location breadcrumb hierarchy', function () {
    $grandparent = Location::factory()->create(['name' => 'Grandparent Edit Breadcrumb Location']);
    $parent = Location::factory()->create([
        'name' => 'Parent Edit Breadcrumb Location',
        'parent_id' => $grandparent->id,
    ]);
    $child = Location::factory()->create([
        'name' => 'Child Edit Breadcrumb Location',
        'parent_id' => $parent->id,
    ]);

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.edit', $child))
        ->assertOk()
        ->assertSeeInOrder([
            route('locations.show', $grandparent),
            route('locations.show', $parent),
            route('locations.show', $child),
            trans('general.update'),
        ]);
});

test('edit page renders when location is in a parent cycle', function () {
    $locationA = Location::factory()->create();
    $locationB = Location::factory()->create();

    DB::table('locations')->where('id', $locationA->id)->update(['parent_id' => $locationB->id]);
    DB::table('locations')->where('id', $locationB->id)->update(['parent_id' => $locationA->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.edit', $locationA))
        ->assertOk();
});
