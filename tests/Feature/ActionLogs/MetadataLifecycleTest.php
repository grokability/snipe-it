<?php

namespace Tests\Feature\ActionLogs;

use App\Enums\ActionType;
use App\Events\CheckoutableCheckedIn;
use App\Events\CheckoutableCheckedOut;
use App\Exceptions\MissingLogTarget;
use App\Models\Asset;
use App\Models\CustomField;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class MetadataLifecycleTest extends TestCase
{
    #[DataProvider('checkoutActions')]
    public function test_log_configuration_is_consumed_before_the_next_update(ActionType $action): void
    {
        $asset = Asset::factory()->create(['name' => 'Before']);
        $target = User::factory()->create();
        $location = Location::factory()->create();
        $asset->name = 'After';
        $asset->setLogActionType($action);
        $asset->setLogTarget($target);
        $asset->setLogNote('Handover');
        $asset->setLogActionDate('2025-02-03 04:05:06');
        $asset->setLogQuantity(3);
        $asset->setLogLocation($location);
        $asset->setLogFilename('handover.txt');
        $this->assertTrue($asset->save());

        $handover = $asset->assetlog()->where('action_type', $action->value)->sole();
        $this->assertSame($target->id, $handover->target_id);
        $this->assertSame('Handover', $handover->note);
        $this->assertSame('2025-02-03 04:05:06', (string) $handover->action_date);
        $this->assertSame(3, (int) $handover->quantity);
        $this->assertSame($location->id, $handover->location_id);
        $this->assertSame('handover.txt', $handover->filename);

        $asset->name = 'Later';
        $this->assertTrue($asset->save());

        $update = $asset->assetlog()->where('action_type', 'update')->sole();
        $this->assertNull($update->target_id);
        $this->assertNull($update->target_type);
        $this->assertNull($update->note);
        $this->assertNull($update->location_id);
        $this->assertNull($update->filename);
        $this->assertSame(1, (int) $update->quantity);
        $this->assertNotSame((string) $handover->action_date, (string) $update->action_date);
        $this->assertSame(['name' => ['old' => 'After', 'new' => 'Later']], json_decode($update->log_meta, true));
        $this->assertNull($asset->getCheckoutLog());
        $this->assertHasTheseActionLogs($asset, ['create', $action->value, 'update']);
    }

    /** @return array<string, array{ActionType}> */
    public static function checkoutActions(): array
    {
        return ['checkout' => [ActionType::Checkout], 'checkin' => [ActionType::CheckinFrom]];
    }

    public function test_unsaved_changes_use_the_locked_database_values_as_the_log_baseline(): void
    {
        $user = User::factory()->create(['first_name' => 'Original', 'jobtitle' => 'Original title']);
        User::whereKey($user->id)->update(['first_name' => 'Database name', 'jobtitle' => 'Database title']);
        $user->first_name = 'Unsaved name';

        $log = $user->logAndSave(ActionType::Update, function (User $locked): void {
            \PHPUnit\Framework\Assert::assertSame('Unsaved name', $locked->first_name);
        });

        $this->assertSame('Unsaved name', $user->fresh()->first_name);
        $this->assertSame('Database title', $user->fresh()->jobtitle);
        $this->assertSame(['first_name' => ['old' => 'Database name', 'new' => 'Unsaved name']], json_decode($log->log_meta, true));
    }

    public function test_callback_changes_override_unsaved_changes(): void
    {
        $user = User::factory()->create(['first_name' => 'Before']);
        $user->first_name = 'Unsaved';

        $log = $user->logAndSave(ActionType::Update, function (User $locked): void {
            $locked->first_name = 'Callback';
        });

        $this->assertSame('Callback', $user->fresh()->first_name);
        $this->assertSame(['first_name' => ['old' => 'Before', 'new' => 'Callback']], json_decode($log->log_meta, true));
    }

    public function test_audit_automatically_diffs_changes_and_snapshots_unchanged_visible_fields(): void
    {
        Notification::fake();
        $this->actingAs(User::factory()->superuser()->create());
        $visible = CustomField::factory()->create(['display_audit' => true]);
        $hidden = CustomField::factory()->create(['display_audit' => false]);
        $asset = Asset::factory()->hasMultipleCustomFields([$visible, $hidden])->create([
            'name' => 'Before', 'last_audit_date' => '2025-01-01 00:00:00',
        ]);
        $asset->custom_fill([$visible->db_column => 'Unchanged', $hidden->db_column => 'Hidden']);
        $this->assertTrue($asset->save());
        $asset->name = 'After';
        $asset->last_audit_date = '2025-02-01 00:00:00';

        $log = $asset->logAudit('Audit', null);

        $this->assertSame([
            'name' => ['old' => 'Before', 'new' => 'After'],
            '_audit_snapshot' => [$visible->db_column => 'Unchanged'],
        ], json_decode($log->log_meta, true));
        $this->assertSame('After', $asset->fresh()->name);
    }

    public function test_audit_snapshot_and_diff_both_contain_a_changed_visible_field(): void
    {
        Notification::fake();
        $this->actingAs(User::factory()->superuser()->create());
        $field = CustomField::factory()->create(['display_audit' => true]);
        $asset = Asset::factory()->hasMultipleCustomFields([$field])->create();
        $asset->custom_fill([$field->db_column => 'Before']);
        $this->assertTrue($asset->save());
        $asset->custom_fill([$field->db_column => 'After']);

        $log = $asset->logAudit(null, null);

        $this->assertSame([
            $field->db_column => ['old' => 'Before', 'new' => 'After'],
            '_audit_snapshot' => [$field->db_column => 'After'],
        ], json_decode($log->log_meta, true));
    }

    public function test_transferred_changes_are_not_saved_when_the_callback_fails(): void
    {
        $user = User::factory()->create(['first_name' => 'Before']);
        $user->first_name = 'Unsaved';

        try {
            $user->logAndSave(ActionType::Update, function (User $locked): void {
                $locked->saveOrFail();
                throw new RuntimeException('Callback failed');
            });
            $this->fail('The callback failure should propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Callback failed', $exception->getMessage());
        }

        $this->assertSame('Before', $user->fresh()->first_name);
        $this->assertSame('Unsaved', $user->first_name);
        $this->assertDatabaseMissing('action_logs', ['item_type' => User::class, 'item_id' => $user->id, 'action_type' => 'update']);
    }

    public function test_checkout_metadata_is_saved_before_its_event_without_an_extra_update(): void
    {
        Notification::fake();
        $asset = Asset::factory()->create(['name' => 'Before', 'serial' => 'Original serial']);
        $target = User::factory()->create();
        $asset->name = 'After';
        $asset->serial = 'Not shown in checkout metadata';

        $log = $asset->logCheckout('Handed over', $target, '2025-02-03 04:05:06');
        $event = new CheckoutableCheckedOut($asset, $target, null, 'Handed over');

        $this->assertSame($log->id, $event->checkoutlog->id);
        $metadata = json_decode($log->log_meta, true);
        $this->assertSame(['name' => ['old' => 'Before', 'new' => 'After']], array_intersect_key($metadata, ['name' => true]));
        $this->assertSame('2025-02-03 04:05:06', $metadata['action_date']['new']);
        $this->assertArrayNotHasKey('serial', $metadata);
        $this->assertSame('2025-02-03 04:05:06', (string) $log->action_date);
        $this->assertSame('After', $asset->fresh()->name);
        $this->assertHasTheseActionLogs($asset, ['create', 'checkout']);
    }

    public function test_checkout_target_validation_precedes_the_model_write(): void
    {
        $asset = Asset::factory()->create(['name' => 'Before']);
        $asset->name = 'After';
        $asset->setLogActionType(ActionType::Checkout);

        try {
            $asset->save();
            $this->fail('A checkout requires a persisted target.');
        } catch (MissingLogTarget $exception) {
            $this->assertSame('All checkout logs require a persisted target.', $exception->getMessage());
        }

        $this->assertSame('Before', $asset->fresh()->name);
        $this->assertHasTheseActionLogs($asset, ['create']);
    }

    public function test_asset_checkout_and_checkin_accept_string_actor_ids(): void
    {
        Event::fake([CheckoutableCheckedOut::class, CheckoutableCheckedIn::class]);
        $actor = User::factory()->create();
        $target = User::factory()->create();
        $asset = Asset::factory()->create();

        $this->assertTrue($asset->checkOut($target, (string) $actor->id));
        Event::assertDispatched(CheckoutableCheckedOut::class, fn ($event) => $event->checkedOutBy->is($actor));

        $this->assertTrue($asset->checkIn((string) $actor->id));
        Event::assertDispatched(CheckoutableCheckedIn::class, fn ($event) => $event->checkedInBy->is($actor));
        $this->assertHasTheseActionLogs($asset, ['create', 'checkout', 'checkin from']);
    }
}
