<?php

namespace Tests\Feature\CustomFieldsets\Api;

use App\Models\CustomFieldset;
use App\Models\User;
use Tests\TestCase;

/**
 * PUT /api/v1/fieldsets/{id} previously filled the model with the
 * entire request body and the model guarded only the primary key, so
 * every other column was mass-assignable. created_by and created_at
 * are audit metadata on a shared schema object and must never be
 * writable from caller input.
 */
class FieldsetAuditMassAssignmentTest extends TestCase
{
    public function test_put_cannot_overwrite_created_by(): void
    {
        $original = User::factory()->create();
        $otherAdmin = User::factory()->superuser()->create();
        $fieldset = CustomFieldset::factory()->create(['created_by' => $original->id]);

        $editor = User::factory()->editCustomFields()->create();

        $this->actingAsForApi($editor)
            ->putJson(route('api.fieldsets.update', $fieldset->id), [
                'name' => 'Renamed fieldset',
                'created_by' => $otherAdmin->id,
            ])
            ->assertOk();

        $fieldset->refresh();
        $this->assertSame('Renamed fieldset', $fieldset->name);
        $this->assertSame($original->id, $fieldset->created_by);
    }

    public function test_put_cannot_overwrite_created_at(): void
    {
        $originalCreatedAt = '2024-03-15 12:00:00';
        $fieldset = CustomFieldset::factory()->create(['created_at' => $originalCreatedAt]);

        $editor = User::factory()->editCustomFields()->create();

        $this->actingAsForApi($editor)
            ->putJson(route('api.fieldsets.update', $fieldset->id), [
                'name' => 'Renamed fieldset',
                'created_at' => '2020-01-01 00:00:00',
            ])
            ->assertOk();

        $fieldset->refresh();
        $this->assertSame($originalCreatedAt, $fieldset->created_at->toDateTimeString());
    }

    public function test_post_cannot_forge_created_by(): void
    {
        $otherAdmin = User::factory()->superuser()->create();
        $creator = User::factory()->createCustomFields()->create();

        $this->actingAsForApi($creator)
            ->postJson(route('api.fieldsets.store'), [
                'name' => 'New fieldset',
                'created_by' => $otherAdmin->id,
            ])
            ->assertOk();

        $fieldset = CustomFieldset::where('name', 'New fieldset')->sole();
        $this->assertSame($creator->id, $fieldset->created_by);
    }
}
