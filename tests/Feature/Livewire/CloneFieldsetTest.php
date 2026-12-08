<?php

use App\Livewire\CloneFieldset;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\User;
use Livewire\Livewire;

test('the component can render', function () {
    $fieldset = CustomFieldset::factory()->create();

    Livewire::actingAs(User::factory()->viewCustomFields()->createCustomFields()->create())
        ->test(CloneFieldset::class, ['id' => $fieldset->id])
        ->assertStatus(200);
});

test('clones fieldset with field order and required flags and redirects to it', function () {
    $original = CustomFieldset::factory()->create();
    [$first, $second] = CustomField::factory()->count(2)->create();
    $original->fields()->attach($first, ['order' => 1, 'required' => true]);
    $original->fields()->attach($second, ['order' => 2, 'required' => false]);

    $user = User::factory()->viewCustomFields()->createCustomFields()->create();

    $component = Livewire::actingAs($user)
        ->test(CloneFieldset::class, ['id' => $original->id])
        ->set('name', 'Cloned Fieldset')
        ->call('submit');

    $clone = CustomFieldset::where('name', 'Cloned Fieldset')->sole();

    $component->assertRedirectToRoute('fieldsets.show', [$clone->id]);
    expect($clone->created_by)->toEqual($user->id);

    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $clone->id,
        'custom_field_id' => $first->id,
        'order' => 1,
        'required' => 1,
    ]);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $clone->id,
        'custom_field_id' => $second->id,
        'order' => 2,
        'required' => 0,
    ]);
});

test('forbids user without customfields create permission', function () {
    $original = CustomFieldset::factory()->create();

    Livewire::actingAs(User::factory()->viewCustomFields()->create())
        ->test(CloneFieldset::class, ['id' => $original->id])
        ->set('name', 'Cloned Fieldset')
        ->call('submit')
        ->assertStatus(403);

    $this->assertDatabaseMissing('custom_fieldsets', ['name' => 'Cloned Fieldset']);
});

test('rejects blank name', function () {
    $original = CustomFieldset::factory()->create();
    $fieldsetCount = CustomFieldset::count();

    Livewire::actingAs(User::factory()->viewCustomFields()->createCustomFields()->create())
        ->test(CloneFieldset::class, ['id' => $original->id])
        ->set('name', '')
        ->call('submit')
        ->assertHasErrors(['name' => 'required']);

    $this->assertDatabaseCount('custom_fieldsets', $fieldsetCount);
});

test('rejects name already used by another fieldset', function () {
    $original = CustomFieldset::factory()->create();
    $fieldsetCount = CustomFieldset::count();

    Livewire::actingAs(User::factory()->viewCustomFields()->createCustomFields()->create())
        ->test(CloneFieldset::class, ['id' => $original->id])
        ->set('name', $original->name)
        ->call('submit')
        ->assertHasErrors(['name' => 'unique']);

    $this->assertDatabaseCount('custom_fieldsets', $fieldsetCount);
});
