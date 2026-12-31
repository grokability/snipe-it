<?php

namespace Tests\Feature\CustomFields;

use App\Livewire\FieldsetFieldPicker;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class CustomFieldsetAtomicityTest extends TestCase
{
    public function test_custom_fieldset_with_fields_cannot_be_deleted_via_api(): void
    {
        $admin = User::factory()->superuser()->create();
        $fieldset = CustomFieldset::factory()->create();
        $emptyFieldset = CustomFieldset::factory()->create();
        // Avoid ALTER TABLE DDL inside LazilyRefreshDatabase on MySQL/MariaDB.
        $field = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $fieldset->fields()->attach($field->id, ['required' => false, 'order' => 1]);

        $this->actingAs($admin);
        $this->assertTrue($emptyFieldset->fresh()->isDeletable());
        $this->assertFalse($fieldset->fresh()->isDeletable());

        // When fields_count is eager-loaded (index DataTable), isDeletable()
        // must not trigger an N+1 query against custom_field_custom_fieldset.
        $fieldsetWithCount = CustomFieldset::withCount('fields as fields_count')->findOrFail($fieldset->id);
        $emptyWithCount = CustomFieldset::withCount('fields as fields_count')->findOrFail($emptyFieldset->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertFalse($fieldsetWithCount->isDeletable());
        $this->assertTrue($emptyWithCount->isDeletable());
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('custom_field_custom_fieldset', $sql);
        }

        $this->actingAsForApi($admin)
            ->deleteJson(route('api.fieldsets.destroy', $fieldset->id))
            ->assertOk()
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('custom_fieldsets', ['id' => $fieldset->id]);
    }

    public function test_custom_fieldset_with_fields_cannot_be_deleted_via_web_or_bulk_delete(): void
    {
        $admin = User::factory()->superuser()->create();
        $fieldset = CustomFieldset::factory()->create();
        $emptyFieldset = CustomFieldset::factory()->create();
        $field = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $fieldset->fields()->attach($field->id, ['required' => false, 'order' => 1]);

        $this->actingAs($admin)
            ->delete(route('fieldsets.destroy', $fieldset->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('custom_fieldsets', ['id' => $fieldset->id]);

        $this->actingAs($admin)
            ->post(route('fieldsets.bulk.delete'), ['ids' => [$fieldset->id, $emptyFieldset->id]])
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHas('multi_error_messages');

        $this->assertDatabaseHas('custom_fieldsets', ['id' => $fieldset->id]);
        $this->assertDatabaseMissing('custom_fieldsets', ['id' => $emptyFieldset->id]);
    }

    public function test_unauthorized_associate_and_destroy_are_rejected_without_existence_oracle(): void
    {
        $user = User::factory()->create();
        $fieldset = CustomFieldset::factory()->create();

        $this->actingAs($user)
            ->post(route('fieldsets.associate', $fieldset->id), ['field_id' => 999999])
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('fieldsets.destroy', 999999))
            ->assertForbidden();

        $this->actingAsForApi($user)
            ->postJson(route('api.customfields.order', 999999), ['item' => [1]])
            ->assertForbidden();

        $this->actingAsForApi($user)
            ->deleteJson(route('api.customfields.destroy', 999999))
            ->assertForbidden();
    }

    public function test_api_and_web_associate_and_disassociate_are_idempotent(): void
    {
        $admin = User::factory()->superuser()->create();
        $fieldset = CustomFieldset::factory()->create();
        $f1 = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $f2 = CustomField::withoutEvents(fn () => CustomField::factory()->create());

        $this->actingAsForApi($admin)
            ->postJson(route('api.customfields.associate', $f1->id), ['fieldset_id' => $fieldset->id])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAsForApi($admin)
            ->postJson(route('api.customfields.associate', $f2->id), ['fieldset_id' => $fieldset->id])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        // Re-associating via API is idempotent and does not duplicate pivot rows.
        $this->actingAsForApi($admin)
            ->postJson(route('api.customfields.associate', $f1->id), ['fieldset_id' => $fieldset->id])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(1, DB::table('custom_field_custom_fieldset')
            ->where('custom_fieldset_id', $fieldset->id)
            ->where('custom_field_id', $f1->id)
            ->count());
        $this->assertSame(0, (int) DB::table('custom_field_custom_fieldset')
            ->where('custom_fieldset_id', $fieldset->id)
            ->where('custom_field_id', $f1->id)
            ->value('order'));
        $this->assertSame(1, (int) DB::table('custom_field_custom_fieldset')
            ->where('custom_fieldset_id', $fieldset->id)
            ->where('custom_field_id', $f2->id)
            ->value('order'));

        // Re-associating via Web rejects cleanly with a validation error.
        Auth::shouldUse('web');
        $this->actingAs($admin->fresh())
            ->post(route('fieldsets.associate', $fieldset->id), ['field_id' => $f1->id])
            ->assertRedirect(route('fieldsets.show', [$fieldset->id]))
            ->assertSessionHasErrors('field_id');

        // API disassociate is idempotent.
        $this->actingAsForApi($admin->fresh())
            ->postJson(route('api.customfields.disassociate', $f1->id), ['fieldset_id' => $fieldset->id])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAsForApi($admin->fresh())
            ->postJson(route('api.customfields.disassociate', $f1->id), ['fieldset_id' => $fieldset->id])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('custom_field_custom_fieldset', [
            'custom_fieldset_id' => $fieldset->id,
            'custom_field_id' => $f1->id,
        ]);

        // Web disassociate detaches under lock and reports error on repeat.
        Auth::shouldUse('web');
        $this->actingAs($admin->fresh())
            ->post(route('fields.disassociate', ['field_id' => $f2->id, 'fieldset_id' => $fieldset->id]))
            ->assertRedirect(route('fieldsets.show', ['fieldset' => $fieldset->id]))
            ->assertSessionHas('success');

        $this->actingAs($admin->fresh())
            ->post(route('fields.disassociate', ['field_id' => $f2->id, 'fieldset_id' => $fieldset->id]))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('custom_field_custom_fieldset', [
            'custom_fieldset_id' => $fieldset->id,
            'custom_field_id' => $f2->id,
        ]);
    }

    public function test_custom_fields_reorder_preserves_concurrent_fields_and_db_unique_blocks_dups(): void
    {
        $admin = User::factory()->superuser()->create();
        $fieldset = CustomFieldset::factory()->create();
        $f1 = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $f2 = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $f3 = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $f4 = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $f5 = CustomField::withoutEvents(fn () => CustomField::factory()->create());

        $fieldset->fields()->attach($f1->id, ['required' => true, 'order' => 1]);
        $fieldset->fields()->attach($f2->id, ['required' => false, 'order' => 2]);

        // Raw DB duplicate insert blocked by cf_fieldset_field_unique.
        $caughtDup = false;
        try {
            DB::transaction(function () use ($fieldset, $f1): void {
                DB::table('custom_field_custom_fieldset')->insert([
                    'custom_fieldset_id' => $fieldset->id,
                    'custom_field_id' => $f1->id,
                    'required' => false,
                    'order' => 9,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $caughtDup = true;
        }
        $this->assertTrue($caughtDup, 'cf_fieldset_field_unique must reject duplicate pivot rows');

        // API postReorder omitting concurrently attached f2 does not crash or detach f2.
        $this->actingAsForApi($admin)
            ->postJson(route('api.customfields.order', $fieldset->id), ['item' => [$f1->id]])
            ->assertOk();

        $attachedIds = $fieldset->fresh()->fields->pluck('id')->all();
        $this->assertContains($f1->id, $attachedIds);
        $this->assertContains($f2->id, $attachedIds);
        $this->assertSame(0, (int) $fieldset->fresh()->fields->firstWhere('id', $f1->id)->pivot->order);
        $this->assertSame(2, (int) $fieldset->fresh()->fields->firstWhere('id', $f2->id)->pivot->order);

        // Livewire FieldsetFieldPicker::reorder keeps all attached fields and required flags.
        Auth::shouldUse('web');
        $this->actingAs($admin->fresh());
        Livewire::test(FieldsetFieldPicker::class, ['fieldset' => $fieldset->fresh()])
            ->call('reorder', $f2->id, 0);

        $reordered = $fieldset->fresh()->fields;
        $this->assertSame([$f2->id, $f1->id], $reordered->pluck('id')->all());
        $this->assertTrue((bool) $reordered->firstWhere('id', $f1->id)->pivot->required);
        $this->assertFalse((bool) $reordered->firstWhere('id', $f2->id)->pivot->required);

        // Livewire FieldsetFieldPicker::bulkAttach deduplicates duplicate IDs without order gaps.
        Livewire::test(FieldsetFieldPicker::class, ['fieldset' => $fieldset->fresh()])
            ->set('selectedAvailableIds', [$f3->id, $f3->id, $f4->id])
            ->call('bulkAttach');

        $afterBulkAttach = $fieldset->fresh()->fields;
        $this->assertSame(3, (int) $afterBulkAttach->firstWhere('id', $f3->id)->pivot->order);
        $this->assertSame(4, (int) $afterBulkAttach->firstWhere('id', $f4->id)->pivot->order);

        // Web makeFieldRequired on detached field f5 must not resurrect it or flash success.
        $this->actingAs($admin->fresh())
            ->post(route('fields.required', ['fieldset_id' => $fieldset->id, 'field_id' => $f5->id]))
            ->assertRedirect(route('fieldsets.show', ['fieldset' => $fieldset->id]))
            ->assertSessionHas('error')
            ->assertSessionMissing('success');

        $this->assertDatabaseMissing('custom_field_custom_fieldset', [
            'custom_fieldset_id' => $fieldset->id,
            'custom_field_id' => $f5->id,
        ]);

        // Web makeFieldRequired on an already-required attached field still flashes success
        // (even on MySQL where UPDATE returns 0 affected rows when the value is unchanged).
        $this->actingAs($admin->fresh())
            ->post(route('fields.required', ['fieldset_id' => $fieldset->id, 'field_id' => $f1->id]))
            ->assertRedirect(route('fieldsets.show', ['fieldset' => $fieldset->id]))
            ->assertSessionHas('success')
            ->assertSessionMissing('error');
    }

    public function test_web_and_bulk_delete_custom_field_reject_attached_and_delete_unattached(): void
    {
        $admin = User::factory()->superuser()->create();
        $fieldset = CustomFieldset::factory()->create();
        $attached = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $unattached1 = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $unattached2 = CustomField::withoutEvents(fn () => CustomField::factory()->create());
        $fieldset->fields()->attach($attached->id, ['required' => false, 'order' => 1]);

        $this->actingAs($admin)
            ->delete(route('fields.destroy', $attached))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('custom_fields', ['id' => $attached->id]);

        $this->actingAs($admin)
            ->delete(route('fields.destroy', $unattached1))
            ->assertRedirect(route('fields.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('custom_fields', ['id' => $unattached1->id]);

        $this->actingAs($admin)
            ->post(route('fields.bulk.delete'), ['ids' => [$attached->id, $unattached2->id]])
            ->assertRedirect(route('fields.index'))
            ->assertSessionHas('success')
            ->assertSessionHas('multi_error_messages');

        $this->assertDatabaseHas('custom_fields', ['id' => $attached->id]);
        $this->assertDatabaseMissing('custom_fields', ['id' => $unattached2->id]);
    }

    public function test_migration_deduplicates_pivot_rows_preserving_required_flag(): void
    {
        $this->markIncompleteIfMySQL('Dropping and re-adding the pivot unique index runs DDL that breaks MySQL LazilyRefreshDatabase transactions.');

        $fieldset = CustomFieldset::factory()->create();
        $field = CustomField::withoutEvents(fn () => CustomField::factory()->create());

        $migration = require database_path('migrations/2026_12_28_061500_add_unique_index_to_custom_field_custom_fieldset_table.php');
        $migration->down();

        DB::table('custom_field_custom_fieldset')->insert([
            'custom_fieldset_id' => $fieldset->id,
            'custom_field_id' => $field->id,
            'required' => false,
            'order' => 2,
        ]);
        DB::table('custom_field_custom_fieldset')->insert([
            'custom_fieldset_id' => $fieldset->id,
            'custom_field_id' => $field->id,
            'required' => true,
            'order' => 1,
        ]);

        $migration->up();

        $rows = DB::table('custom_field_custom_fieldset')
            ->where('custom_fieldset_id', $fieldset->id)
            ->where('custom_field_id', $field->id)
            ->get();

        $this->assertCount(1, $rows);
        $this->assertTrue((bool) $rows->first()->required);

        // Re-running up() must remain idempotent when the unique index already exists.
        $migration->up();
        $this->assertCount(1, DB::table('custom_field_custom_fieldset')
            ->where('custom_fieldset_id', $fieldset->id)
            ->where('custom_field_id', $field->id)
            ->get());
    }
}
