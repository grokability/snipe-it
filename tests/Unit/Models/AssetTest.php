<?php

namespace Tests\Unit\Models;

use App\Http\Controllers\Assets\BulkAssetsController;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Component;
use App\Models\Depreciation;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

test('required serial is checked by validation and save without changing rules', function () {
    $model = AssetModel::factory()->create(['require_serial' => 1]);
    $asset = Asset::factory()->make(['model_id' => $model->id, 'serial' => null]);
    $rules = $asset->getRules();

    expect($asset->isValid())->toBeFalse();
    expect($asset->getErrors()->has('serial'))->toBeTrue();
    expect($asset->save())->toBeFalse();
    expect($asset->getRules())->toBe($rules);

    $asset->serial = 'REQUIRED-SERIAL-1';

    expect($asset->isValid())->toBeTrue();
    expect($asset->save())->toBeTrue();
    expect($asset->getRules())->toBe($rules);
});

test('serial requirement is rechecked when switching models', function () {
    $requiredModel = AssetModel::factory()->create(['require_serial' => 1]);
    $optionalModel = AssetModel::factory()->create(['require_serial' => 0]);
    $asset = Asset::factory()->make(['model_id' => $requiredModel->id, 'serial' => null]);

    expect($asset->save())->toBeFalse();

    $asset->model()->associate($optionalModel);

    expect($asset->isValid())->toBeTrue();
    expect($asset->save())->toBeTrue();

    $asset->model()->associate($requiredModel);

    expect($asset->isValid())->toBeFalse();
    expect($asset->save())->toBeFalse();
    expect($asset->getErrors()->has('serial'))->toBeTrue();
});

test('auto increment', function () {
    $this->settings->enableAutoIncrement();

    $a = Asset::factory()->create(['asset_tag' => Asset::autoincrement_asset()]);
    $b = Asset::factory()->create(['asset_tag' => Asset::autoincrement_asset()]);

    $this->assertModelExists($a);
    $this->assertModelExists($b);
});

test('auto increment collision', function () {
    $this->settings->enableAutoIncrement();

    // we have to do this by hand to 'simulate' two web pages being open at the same time
    $a = Asset::factory()->make(['asset_tag' => Asset::autoincrement_asset()]);
    $b = Asset::factory()->make(['asset_tag' => Asset::autoincrement_asset()]);

    expect($a->save())->toBeTrue();
    expect($b->save())->toBeFalse();
});

test('auto increment double', function () {
    // make one asset with the autoincrement *ONE* higher than the next auto-increment
    // make sure you can then still make another
    $this->settings->enableAutoIncrement();

    $gap_number = Asset::autoincrement_asset(1);
    $final_number = Asset::autoincrement_asset(2);
    $a = Asset::factory()->make(['asset_tag' => $gap_number]); // make an asset with an ID that is one *over* the next increment
    $b = Asset::factory()->make(['asset_tag' => Asset::autoincrement_asset()]); // but also make one with one that is *at* the next increment
    expect($a->save())->toBeTrue();
    expect($b->save())->toBeTrue();

    // and ensure a final asset ends up at *two* over what would've been the next increment at the start
    $c = Asset::factory()->make(['asset_tag' => Asset::autoincrement_asset()]);
    expect($c->save())->toBeTrue();
    expect($c->asset_tag)->toEqual($final_number);
});

test('auto increment gap and backfill', function () {
    // make one asset 3 higher than the next auto-increment
    // manually make one that's 1 lower than that
    // make sure the next one is one higher than the 3 higher one.
    $this->settings->enableAutoIncrement();

    $big_gap = Asset::autoincrement_asset(3);
    $final_result = Asset::autoincrement_asset(4);
    $backfill_one = Asset::autoincrement_asset(0);
    $backfill_two = Asset::autoincrement_asset(1);
    $backfill_three = Asset::autoincrement_asset(2);
    $a = Asset::factory()->create(['asset_tag' => $big_gap]);
    $this->assertModelExists($a);

    $b = Asset::factory()->create(['asset_tag' => $backfill_one]);
    $this->assertModelExists($b);

    $c = Asset::factory()->create(['asset_tag' => $backfill_two]);
    $this->assertModelExists($c);

    $d = Asset::factory()->create(['asset_tag' => $backfill_three]);
    $this->assertModelExists($d);

    $final = Asset::factory()->create(['asset_tag' => Asset::autoincrement_asset()]);
    $this->assertModelExists($final);
    expect($final->asset_tag)->toEqual($final_result);
});

test('prefixless autoincrement backfill', function () {
    // TODO: COPYPASTA FROM above, is there a way to still run this test but not have it be so duplicative?
    $this->settings->enableAutoIncrement()->set(['auto_increment_prefix' => '']);

    $big_gap = Asset::autoincrement_asset(3);
    $final_result = Asset::autoincrement_asset(4);
    $backfill_one = Asset::autoincrement_asset(0);
    $backfill_two = Asset::autoincrement_asset(1);
    $backfill_three = Asset::autoincrement_asset(2);
    $a = Asset::factory()->create(['asset_tag' => $big_gap]);
    $this->assertModelExists($a);

    $b = Asset::factory()->create(['asset_tag' => $backfill_one]);
    $this->assertModelExists($b);

    $c = Asset::factory()->create(['asset_tag' => $backfill_two]);
    $this->assertModelExists($c);

    $d = Asset::factory()->create(['asset_tag' => $backfill_three]);
    $this->assertModelExists($d);

    $final = Asset::factory()->create(['asset_tag' => Asset::autoincrement_asset()]);
    $this->assertModelExists($final);
    expect($final->asset_tag)->toEqual($final_result);
});

test('unzerofilled prefixless autoincrement backfill', function () {
    // TODO: COPYPASTA FROM above (AGAIN), is there a way to still run this test but not have it be so duplicative?
    $this->settings->enableAutoIncrement()->set(['auto_increment_prefix' => '', 'zerofill_count' => 0]);

    $big_gap = Asset::autoincrement_asset(3);
    $final_result = Asset::autoincrement_asset(4);
    $backfill_one = Asset::autoincrement_asset(0);
    $backfill_two = Asset::autoincrement_asset(1);
    $backfill_three = Asset::autoincrement_asset(2);
    $a = Asset::factory()->create(['asset_tag' => $big_gap]);
    $this->assertModelExists($a);

    $b = Asset::factory()->create(['asset_tag' => $backfill_one]);
    $this->assertModelExists($b);

    $c = Asset::factory()->create(['asset_tag' => $backfill_two]);
    $this->assertModelExists($c);

    $d = Asset::factory()->create(['asset_tag' => $backfill_three]);
    $this->assertModelExists($d);

    $final = Asset::factory()->create(['asset_tag' => Asset::autoincrement_asset()]);
    $this->assertModelExists($final);
    expect($final->asset_tag)->toEqual($final_result);
});

test('auto increment big', function () {
    $this->settings->enableAutoIncrement();

    // we have to do this by hand to 'simulate' two web pages being open at the same time
    $a = Asset::factory()->make(['asset_tag' => Asset::autoincrement_asset()]);
    $b = Asset::factory()->make(['asset_tag' => 'ABCD'.(PHP_INT_MAX - 1)]);

    expect($a->save())->toBeTrue();
    expect($b->save())->toBeTrue();
    $matches = [];
    preg_match('/\d+/', $a->asset_tag, $matches);
    // AssetObserver::created updates next_auto_tag_base via a
    // query-builder UPDATE and intentionally does NOT mutate the
    // static Setting cache. Read the committed value
    // off the DB rather than the cache.
    $committedBase = (int) DB::table('settings')->value('next_auto_tag_base');
    expect($committedBase)->toEqual($matches[0] + 1, "Next auto increment number should be the last normally-saved one plus one, but isn't");
});

test('concurrent asset create does not regress next auto tag base', function () {
    // Regression test for issue #19744. Two parallel asset-create
    // requests both read next_auto_tag_base, then both try to write
    // their own catch-up value. If the second writer naively saves,
    // it clobbers the first writer's higher value. The fix (and
    // this test) uses a conditional UPDATE that leaves the higher
    // value alone.
    $this->settings->enableAutoIncrement();

    // Prime the in-process Setting cache so the observer later reads
    // this stale object instead of refetching from the DB.
    $settings = Setting::getSettings();
    $staleBase = $settings->next_auto_tag_base;

    // Simulate a concurrent writer that already won the race and
    // bumped next_auto_tag_base past our stale read. Direct DB
    // update bypasses the Setting-save cache invalidation, which
    // is exactly what a sibling PHP process on the same DB would
    // do from this process's point of view.
    $winnerBase = $staleBase + 500;
    DB::table('settings')->where('id', $settings->id)->update([
        'next_auto_tag_base' => $winnerBase,
    ]);

    // Create an asset at the stale value. The observer will see
    // the cached $settings (which still thinks the base is
    // $staleBase) and try to catch next_auto_tag_base up to
    // $staleBase + 1.
    $asset = Asset::factory()->create([
        'asset_tag' => 'ABCD'.$staleBase,
    ]);
    $this->assertModelExists($asset);

    // The DB value must still be the higher value from the
    // simulated concurrent writer, not clobbered down to our
    // smaller catch-up.
    $actual = DB::table('settings')->where('id', $settings->id)->value('next_auto_tag_base');
    expect($actual)->toEqual($winnerBase, 'next_auto_tag_base was regressed by a stale catch-up write');
});

test('rolled back asset create does not inflate next auto tag base for subsequent creates', function () {
    // Regression for #19954. A sync-adapter record wraps its
    // asset create in DB::transaction. Before the fix, AssetObserver's
    // $settings->refresh() mutated the static Setting cache
    // instance in-process. When a later step in the same record
    // failed and the transaction rolled back, the DB UPDATE to
    // next_auto_tag_base rolled back but the inflated cache
    // survived. Subsequent records in the same long-running
    // process generated asset tags far beyond the committed DB
    // value.
    $this->settings->enableAutoIncrement();
    $baselineBase = Setting::getSettings()->next_auto_tag_base;

    try {
        DB::transaction(function () {
            Asset::factory()->create(['asset_tag' => Asset::autoincrement_asset()]);
            // Simulate the sync-adapter record failing after the
            // asset-save observer ran, forcing a rollback of the
            // transaction that bumped next_auto_tag_base.
            throw new \RuntimeException('simulated sync record failure');
        });
        $this->fail('Transaction should have rolled back.');
    } catch (\RuntimeException $e) {
        expect($e->getMessage())->toBe('simulated sync record failure');
    }

    // Committed DB value must still be the pre-create baseline.
    expect((int) DB::table('settings')->value('next_auto_tag_base'))->toBe($baselineBase, 'Rolled-back asset create must not advance the committed next_auto_tag_base.');

    // The next autoincrement call must honor the DB value, not a
    // stale cache instance that still remembers the aborted bump.
    $nextTag = Asset::autoincrement_asset();
    preg_match('/\d+/', $nextTag, $matches);
    expect((int) $matches[0])->toBe($baselineBase, 'autoincrement_asset must read next_auto_tag_base from the committed DB state after a rollback.');
});

test('rolled back asset create does not inflate legacy increment path', function () {
    // Legacy branch (no auto_increment_prefix, non-numeric tags
    // etc.) runs the else-branch increment path in
    // AssetObserver::created. Same rollback-safety expectation.
    $this->settings->enableAutoIncrement()->set(['auto_increment_prefix' => '']);
    $baselineBase = (int) DB::table('settings')->value('next_auto_tag_base');

    try {
        DB::transaction(function () {
            // A non-numeric asset_tag drives the observer down the
            // legacy increment path instead of the parse-and-UPDATE
            // branch.
            Asset::factory()->create(['asset_tag' => 'manual-tag-rollback']);
            throw new \RuntimeException('simulated legacy-path failure');
        });
        $this->fail('Transaction should have rolled back.');
    } catch (\RuntimeException $e) {
        expect($e->getMessage())->toBe('simulated legacy-path failure');
    }

    expect((int) DB::table('settings')->value('next_auto_tag_base'))->toBe($baselineBase, 'Legacy-path increment must not survive a transaction rollback.');
});

test('next auto tag base update does not touch settings updated at', function () {
    // Regression for issue #19744. Two concurrent asset-create
    // requests both updated the settings row via the Eloquent
    // builder, which auto-appends `settings.updated_at = NOW()`
    // to the SET clause. MariaDB 12's stricter MVCC raises error
    // 1020 (`Record has changed since last read`) when two
    // transactions race on the same row with that shape. The fix
    // routes through the raw query builder so the UPDATE touches
    // only `next_auto_tag_base`, leaving updated_at alone and
    // keeping the concurrent writes semantically disjoint.
    $this->settings->enableAutoIncrement();

    $capturedStatements = [];
    DB::listen(function ($query) use (&$capturedStatements) {
        if (str_starts_with($query->sql, 'update "settings"') || str_starts_with($query->sql, 'update `settings`')) {
            $capturedStatements[] = $query->sql;
        }
    });

    Asset::factory()->create(['asset_tag' => Asset::autoincrement_asset()]);

    $this->assertNotEmpty($capturedStatements, 'expected AssetObserver::created to emit at least one settings UPDATE');
    foreach ($capturedStatements as $sql) {
        $this->assertStringNotContainsStringIgnoringCase('updated_at', $sql, "settings UPDATE must not touch updated_at: {$sql}");
    }
});

test('next auto tag base update is deferred until after commit', function () {
    // Regression for issue #19744. The settings UPDATE used to
    // fire inside the asset-create DB::transaction, holding a
    // row lock on the settings row until commit and racing with
    // any concurrent writer on the same row. The fix moves the
    // UPDATE into a DB::afterCommit callback so it runs outside
    // the asset-insert window. Inside the transaction the row
    // must still carry the pre-create value.
    $this->settings->enableAutoIncrement();
    $baselineBase = (int) DB::table('settings')->value('next_auto_tag_base');

    DB::transaction(function () use ($baselineBase) {
        Asset::factory()->create(['asset_tag' => Asset::autoincrement_asset()]);
        // The observer's afterCommit callback hasn't fired yet
        // since the transaction is still open. The DB value
        // must still match the baseline.
        expect((int) DB::table('settings')->value('next_auto_tag_base'))->toBe($baselineBase, 'settings bump must not fire inside the asset-create transaction');
    });

    // After commit, the deferred callback has run and bumped the
    // counter.
    expect((int) DB::table('settings')->value('next_auto_tag_base'))->toBeGreaterThan($baselineBase, 'settings bump must fire after the asset-create transaction commits');
});

test('auto increment almost big', function () {
    // TODO: this looks pretty close to the one above, could we maybe squish them together?
    $this->settings->enableAutoIncrement();

    // we have to do this by hand to 'simulate' two web pages being open at the same time
    $a = Asset::factory()->make(['asset_tag' => Asset::autoincrement_asset()]);
    $b = Asset::factory()->make(['asset_tag' => 'ABCD'.(PHP_INT_MAX - 2)]);

    expect($a->save())->toBeTrue();
    expect($b->save())->toBeTrue();
    $matches = [];
    preg_match('/\d+/', $b->asset_tag, $matches); // this is *b*, not *a* - slight difference from above test
    // See the DB-vs-cache rationale in 'auto increment big' (#19954).
    $committedBase = (int) DB::table('settings')->value('next_auto_tag_base');
    expect($committedBase)->toEqual($matches[0] + 1, "Next auto increment number should be the last normally-saved one plus one, but isn't");
});

test('warranty expires attribute', function () {
    $asset = Asset::factory()
        ->create(
            [
                'model_id' => AssetModel::factory()
                    ->create(
                        [
                            'category_id' => Category::factory()->assetLaptopCategory()->create()->id,
                        ]
                    )->id,
                'warranty_months' => 24,
                'purchase_date' => Carbon::createFromDate(2017, 1, 1)->hour(0)->minute(0)->second(0),
            ]);

    expect($asset->purchase_date->format('Y-m-d'))->toEqual(Carbon::createFromDate(2017, 1, 1)->format('Y-m-d'));
    expect($asset->warranty_expires->format('Y-m-d'))->toEqual(Carbon::createFromDate(2019, 1, 1)->format('Y-m-d'));
});

test('warranty expires stays in the last month for a purchase late in the month', function () {
    $asset = Asset::factory()->create([
        'warranty_months' => 1,
        'purchase_date' => '2026-08-31',
    ]);
    expect($asset->warranty_expires->format('Y-m-d'))->toEqual('2026-09-30');

    $asset = Asset::factory()->create([
        'warranty_months' => 1,
        'purchase_date' => '2026-01-31',
    ]);
    expect($asset->warranty_expires->format('Y-m-d'))->toEqual('2026-02-28');
});

test('eol progress percent returns expected value', function () {
    Carbon::setTestNow(Carbon::create(2026, 1, 1, 0, 0, 0));

    try {
        $asset = Asset::factory()->create([
            'purchase_date' => '2025-01-01',
            'eol_explicit' => 1,
        ]);

        $asset->asset_eol_date = '2027-01-01';
        $asset->save();
        $asset->refresh();

        expect($asset->eolProgressPercent())->toBe(50.0);
    } finally {
        Carbon::setTestNow();
    }
});

test('depreciation progress percent returns expected value', function () {
    Carbon::setTestNow(Carbon::create(2026, 1, 1, 0, 0, 0));

    try {
        $depreciation = Depreciation::factory()->create(['months' => 24]);
        $model = AssetModel::factory()->create(['depreciation_id' => $depreciation->id]);

        $asset = Asset::factory()->create([
            'model_id' => $model->id,
            'purchase_date' => '2025-01-01',
        ]);

        expect($asset->depreciationProgressPercent())->toBe(50.0);
    } finally {
        Carbon::setTestNow();
    }
});

test('warranty progress percent returns zero without required dates', function () {
    $asset = Asset::factory()->create([
        'purchase_date' => null,
        'warranty_months' => 24,
    ]);

    expect($asset->warrantyProgressPercent())->toBe(0.0);
});

test('assigned type without assign to', function () {
    // Model-level rule: assigned_type is required_with:assigned_to.
    // assigned_to is not in $fillable so we use a raw DB write to simulate
    // legacy / inconsistent data, then verify the model treats the row as invalid.
    $user = User::factory()->create();
    $asset = Asset::factory()->create();

    DB::table('assets')->where('id', $asset->id)->update(['assigned_to' => $user->id, 'assigned_type' => null]);
    $asset->refresh();

    expect($asset->isValid())->toBeFalse();
});

test('get image url method', function () {
    // Build expected URLs through the same disk the model uses so
    // the assertion stays valid whether or not the public disk is
    // faked (base setUp fakes it under --parallel).
    $publicDisk = \Illuminate\Support\Facades\Storage::disk('public');

    $category = Category::factory()->create(['image' => 'category-image.jpg']);
    $model = AssetModel::factory()->for($category)->create(['image' => 'asset-model-image.jpg']);
    $asset = Asset::factory()->for($model, 'model')->create(['image' => 'asset-image.jpg']);

    expect($asset->getImageUrl())->toEqual($publicDisk->url('assets/asset-image.jpg'));

    $asset->update(['image' => null]);

    expect($asset->refresh()->getImageUrl())->toEqual($publicDisk->url('models/asset-model-image.jpg'));

    $model->update(['image' => null]);

    expect($asset->refresh()->getImageUrl())->toEqual($publicDisk->url('categories/category-image.jpg'));

    $category->image = null;
    $category->save();

    expect($asset->refresh()->getImageUrl())->toBeFalse();

    // handles case where model does not exist
    $asset->model_id = 9999999;
    $asset->forceSave();

    expect($asset->refresh()->getImageUrl())->toBeFalse();
});

test('undeployable status returns falseif asset is deployable', function () {
    $assets = Asset::factory()->count(3)->create();
    $asset_ids = $assets->pluck('id')->toArray();

    $bulk_assets = new BulkAssetsController;

    $result = $bulk_assets->hasUndeployableStatus($asset_ids);

    expect($result)->toBeFalse();
});

test('undeployable status returns trueand tags if asset is un deployable', function () {
    $deployable = Asset::factory()->create();
    $undeployableStatus = Statuslabel::factory()->create(['deployable' => 0]);
    $undeployable = Asset::factory()->create(
        [
            'status_id' => $undeployableStatus->id,
        ]);

    $bulk_assets = new BulkAssetsController;

    $result = $bulk_assets->hasUndeployableStatus([$deployable->id, $undeployable->id]);

    expect($result)->toBeArray();
    expect($result['status'])->toBeTrue();
    expect($result['tags'][0]['id'])->toEqual($undeployable->id);
    expect($result['tags'][0]['asset_tag'])->toEqual($undeployable->asset_tag);
});

test('undeployable status check filters out undeployable ids', function () {
    $deployable = Asset::factory()->create();
    $undeployableStatus = Statuslabel::factory()->create(['deployable' => 0]);
    $undeployable = Asset::factory()->create(
        [
            'status_id' => $undeployableStatus->id,
        ]);

    $bulk_assets = new BulkAssetsController;

    $result = $bulk_assets->hasUndeployableStatus([$deployable->id, $undeployable->id]);

    $undeployableIds = array_column($result['tags'], 'id');
    $filtered = array_diff([$deployable->id, $undeployable->id], $undeployableIds);

    expect(array_values($filtered))->toEqual([$deployable->id]);
});

test('asset accessories relationship uses accessory checkout rows', function () {
    $asset = Asset::factory()->create();
    $otherAsset = Asset::factory()->create();

    // See 'asset components calculated total uses assigned quantity'
    // for why per-unit cost must be seeded via withInitialAcquisition
    // rather than a create-array override.
    $primaryAccessory = Accessory::factory()->withInitialAcquisition(null, 10.0)->create();
    $secondaryAccessory = Accessory::factory()->withInitialAcquisition(null, 15.0)->create();

    AccessoryCheckout::factory()->create([
        'accessory_id' => $primaryAccessory->id,
        'assigned_to' => $asset->id,
        'assigned_type' => Asset::class,
    ]);
    AccessoryCheckout::factory()->create([
        'accessory_id' => $primaryAccessory->id,
        'assigned_to' => $asset->id,
        'assigned_type' => Asset::class,
    ]);
    AccessoryCheckout::factory()->create([
        'accessory_id' => $secondaryAccessory->id,
        'assigned_to' => $asset->id,
        'assigned_type' => Asset::class,
    ]);
    AccessoryCheckout::factory()->create([
        'accessory_id' => $primaryAccessory->id,
        'assigned_to' => $otherAsset->id,
        'assigned_type' => Asset::class,
    ]);

    expect($asset->accessories()->get())->toHaveCount(3);
    expect($asset->getAccessoryCost())->toBe(35.0);
});

test('asset components calculated total uses assigned quantity', function () {
    $asset = Asset::factory()->create();

    // Per-unit cost lives on the initial OrderItem the observer
    // writes; withInitialAcquisition seeds that OrderItem's price so
    // calculatedPurchaseCost (via lastOrderDefaults) reads the
    // expected value back for this test.
    $firstComponent = Component::factory()->withInitialAcquisition(null, 10.0)->create();
    $secondComponent = Component::factory()->withInitialAcquisition(null, 25.0)->create();

    $asset->components()->attach($firstComponent->id, [
        'assigned_qty' => 3,
        'created_by' => User::factory()->create()->id,
        'created_at' => now(),
    ]);

    $asset->components()->attach($secondComponent->id, [
        'assigned_qty' => 2,
        'created_by' => User::factory()->create()->id,
        'created_at' => now(),
    ]);

    $freshAsset = $asset->fresh();

    expect($freshAsset->components->sum('calculated_purchase_cost'))->toEqual(80);
    expect($freshAsset->getComponentCost())->toBe(80.0);
});

test('asset components calculated total treats null purchase cost as zero', function () {
    $asset = Asset::factory()->create();

    // Force the observer-written OrderItem's price to null AND null
    // out the parent's default_purchase_cost so lastOrderDefaults
    // returns unit_cost=null; calculatedPurchaseCost coerces to 0.0
    // when assigned to an asset.
    $componentWithoutCost = Component::factory()->create(['default_purchase_cost' => null]);
    $componentWithoutCost->orderItems()->update(['price' => null]);

    $asset->components()->attach($componentWithoutCost->id, [
        'assigned_qty' => 4,
        'created_by' => User::factory()->create()->id,
        'created_at' => now(),
    ]);

    $freshAsset = $asset->fresh();

    expect($freshAsset->components->first()->calculated_purchase_cost)->toBe(0.0);
    expect($freshAsset->components->sum('calculated_purchase_cost'))->toEqual(0);
    expect($freshAsset->getComponentCost())->toBe(0.0);
});
