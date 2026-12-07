<?php

use App\Events\CheckoutableCheckedOut;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Company;
use App\Models\Component;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Supplier;
use App\Models\User;

pest()->group('custom-reporting');

beforeEach(function () {
    $this->actor = User::factory()->canViewReports()->create();
});

test('requires permission to view page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('reports.custom.component'))
        ->assertForbidden();
});

test('requires permission to run report', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('reports.custom.component.run'), [
            //
        ])
        ->assertForbidden();
});

test('can load custom report page', function () {
    $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports.custom.component'))
        ->assertOk();
});

test('custom component report validation', function () {
    // Invalid date formats are rejected
    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'purchase_start' => 'not-a-date',
            'purchase_end' => 'not-a-date',
            'checkout_date_start' => 'not-a-date',
            'checkout_date_end' => 'not-a-date',
            'created_start' => 'not-a-date',
            'created_end' => 'not-a-date',
            'last_updated_start' => 'not-a-date',
            'last_updated_end' => 'not-a-date',
        ])->assertSessionHasErrors([
            'purchase_start', 'purchase_end',
            'checkout_date_start', 'checkout_date_end',
            'created_start', 'created_end',
            'last_updated_start', 'last_updated_end',
        ]);

    // End date must be on or after start date
    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'purchase_start' => '2024-12-31',
            'purchase_end' => '2024-01-01',
            'checkout_date_start' => '2024-12-31',
            'checkout_date_end' => '2024-01-01',
            'created_start' => '2024-12-31',
            'created_end' => '2024-01-01',
            'last_updated_start' => '2024-12-31',
            'last_updated_end' => '2024-01-01',
        ])->assertSessionHasErrors([
            'purchase_end', 'checkout_date_end', 'created_end', 'last_updated_end',
        ]);

    // Non-numeric values are rejected, and last_updated_before must be an integer
    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'quantity_start' => 'abc',
            'quantity_end' => 'abc',
            'min_quantity_start' => 'abc',
            'min_quantity_end' => 'abc',
            'unit_cost_start' => 'abc',
            'unit_cost_end' => 'abc',
            'last_updated_before' => 'not-an-integer',
        ])->assertSessionHasErrors([
            'quantity_start', 'quantity_end',
            'min_quantity_start', 'min_quantity_end',
            'unit_cost_start', 'unit_cost_end',
            'last_updated_before',
        ]);

    // End must be >= start for numeric ranges
    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'quantity_start' => 10, 'quantity_end' => 1,
            'min_quantity_start' => 10, 'min_quantity_end' => 1,
            'unit_cost_start' => 100, 'unit_cost_end' => 1,
        ])->assertSessionHasErrors(['quantity_end', 'min_quantity_end', 'unit_cost_end']);
});

test('custom component report headers', function () {
    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'id' => '1',
            'company' => '1',
            'category' => '1',
            'component_name' => '1',
            'manufacturer' => '1',
            'model' => '1',
            'serial' => '1',
            'purchase_date' => '1',
            'quantity' => '1',
            'min_amount' => '1',
            'unit_cost' => '1',
            'order' => '1',
            'supplier' => '1',
            'location' => '1',
            'location_address' => '1',
            'checkout_date' => '1',
            'created_at' => '1',
            'updated_at' => '1',
            'deleted_at' => '1',
            'notes' => '1',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse([
            trans('general.id'),
            trans('general.company'),
            trans('general.category'),
            trans('admin/components/general.component_name'),
            trans('general.manufacturer'),
            trans('general.model_no'),
            trans('general.serial_number'),
            trans('general.purchase_date'),
            trans('general.quantity'),
            trans('general.min_amt'),
            trans('general.unit_cost'),
            trans('admin/hardware/form.order'),
            trans('general.supplier'),
            trans('general.location'),
            trans('general.address'),
            trans('general.city'),
            trans('general.state'),
            trans('general.country'),
            trans('general.zip'),
            trans('general.created_at'),
            trans('general.updated_at'),
            trans('general.deleted'),
            trans('general.notes'),
        ]);
});

test('omitted columns are excluded from report headers', function () {
    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'id' => '1',
            'component_name' => '1',
            // company and category intentionally omitted
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertDontSeeTextInStreamedResponse([
            trans('general.company'),
            trans('general.category'),
        ]);
});

test('limiting by company', function () {
    [$companyA, $companyB] = Company::factory()
        ->count(2)
        ->sequence(
            ['name' => 'Company A'],
            ['name' => 'Company B'],
        )
        ->create()
        ->all();

    Component::factory()
        ->count(2)
        ->sequence(
            ['company_id' => $companyA->id, 'name' => 'Component for Company A'],
            ['company_id' => $companyB->id, 'name' => 'Component for Company B'],
        )
        ->create();

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'company' => '1',
            'by_company_id' => [
                $companyA->id,
            ],
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeePairsInStreamedResponse(['Company' => 'Company A', 'Component Name' => 'Component for Company A'])
        ->assertDontSeeTextInStreamedResponse('Component for Company B');
});

test('limiting by category', function () {
    [$categoryA, $categoryB] = Category::factory()
        ->count(2)
        ->sequence(
            ['name' => 'Category A'],
            ['name' => 'Category B'],
        )
        ->create()
        ->all();

    Component::factory()
        ->count(2)
        ->sequence(
            ['category_id' => $categoryA->id, 'name' => 'Component for Category A'],
            ['category_id' => $categoryB->id, 'name' => 'Component for Category B'],
        )
        ->create();

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'category' => '1',
            'by_category_id' => [
                $categoryA->id,
            ],
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeePairsInStreamedResponse(['Category' => 'Category A', 'Component Name' => 'Component for Category A'])
        ->assertDontSeeTextInStreamedResponse('Component for Category B');
});

test('limiting by manufacturer', function () {
    [$manufacturerA, $manufacturerB] = Manufacturer::factory()
        ->count(2)
        ->sequence(
            ['name' => 'Manufacturer A'],
            ['name' => 'Manufacturer B'],
        )
        ->create()
        ->all();

    Component::factory()
        ->count(2)
        ->sequence(
            ['manufacturer_id' => $manufacturerA->id, 'name' => 'Component for Manufacturer A'],
            ['manufacturer_id' => $manufacturerB->id, 'name' => 'Component for Manufacturer B'],
        )
        ->create();

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'manufacturer' => '1',
            'by_manufacturer_id' => [
                $manufacturerA->id,
            ],
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeePairsInStreamedResponse(['Manufacturer' => 'Manufacturer A', 'Component Name' => 'Component for Manufacturer A'])
        ->assertDontSeeTextInStreamedResponse('Component for Manufacturer B');
});

test('limiting by supplier', function () {
    [$supplierA, $supplierB] = Supplier::factory()
        ->count(2)
        ->sequence(
            ['name' => 'Supplier A'],
            ['name' => 'Supplier B'],
        )
        ->create()
        ->all();

    Component::factory()
        ->count(2)
        ->sequence(
            ['default_supplier_id' => $supplierA->id, 'name' => 'Component for Supplier A'],
            ['default_supplier_id' => $supplierB->id, 'name' => 'Component for Supplier B'],
        )
        ->create();

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'supplier' => '1',
            'by_supplier_id' => [
                $supplierA->id,
            ],
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeePairsInStreamedResponse(['Supplier' => 'Supplier A', 'Component Name' => 'Component for Supplier A'])
        ->assertDontSeeTextInStreamedResponse('Component for Supplier B');
});

test('limiting by location', function () {
    [$locationA, $locationB] = Location::factory()
        ->count(2)
        ->sequence(
            ['name' => 'Location A'],
            ['name' => 'Location B'],
        )
        ->create()
        ->all();

    Component::factory()
        ->count(2)
        ->sequence(
            ['location_id' => $locationA->id, 'name' => 'Component for Location A'],
            ['location_id' => $locationB->id, 'name' => 'Component for Location B'],
        )
        ->create();

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'location' => '1',
            'by_location_id' => [
                $locationA->id,
            ],
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeePairsInStreamedResponse(['Location' => 'Location A', 'Component Name' => 'Component for Location A'])
        ->assertDontSeeTextInStreamedResponse('Component for Location B');
});

test('limiting by name', function () {
    Component::factory()->create(['name' => 'RAM']);
    Component::factory()->create(['name' => 'Hard Drive']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'by_name' => 'RAM',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeePairsInStreamedResponse(['Component Name' => 'RAM'])
        ->assertDontSeeTextInStreamedResponse('Hard Drive');
});

test('limiting by model number', function () {
    Component::factory()->create(['name' => 'Component A', 'model_number' => 'MODEL-001']);
    Component::factory()->create(['name' => 'Component B', 'model_number' => 'MODEL-002']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'model' => '1',
            'by_model_number' => 'MODEL-001',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeePairsInStreamedResponse(['Model No.' => 'MODEL-001', 'Component Name' => 'Component A'])
        ->assertDontSeeTextInStreamedResponse('MODEL-002');
});

test('limiting by order number', function () {
    // Under the new Orders / OrderItems model, order_number lives on
    // the Order and each Component links via a polymorphic OrderItem.
    // The report's `by_order_number` filter now walks that relation
    // (whereHas('orders')) instead of the removed
    // components.order_number column, and the export's `order`
    // column plucks distinct order numbers from the eager-loaded
    // relation.
    $componentA = Component::factory()->create(['name' => 'Component A']);
    $componentB = Component::factory()->create(['name' => 'Component B']);

    $orderA = \App\Models\Order::create(['order_number' => 'ORD-001']);
    $orderB = \App\Models\Order::create(['order_number' => 'ORD-002']);
    \App\Models\OrderItem::create([
        'order_id' => $orderA->id,
        'item_type' => Component::class,
        'item_id' => $componentA->id,
        'qty' => 1,
    ]);
    \App\Models\OrderItem::create([
        'order_id' => $orderB->id,
        'item_type' => Component::class,
        'item_id' => $componentB->id,
        'qty' => 1,
    ]);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'order' => '1',
            'by_order_number' => 'ORD-001',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeePairsInStreamedResponse(['Order Number' => 'ORD-001', 'Component Name' => 'Component A'])
        ->assertDontSeeTextInStreamedResponse('ORD-002')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('limiting by purchase date range', function () {
    // purchase_date lives on the initial OrderItem's Order now;
    // withInitialAcquisition seeds that Order's date so the report's
    // Orders-EXISTS subquery matches Component A but not Component B.
    Component::factory()->withInitialAcquisition(null, null, '2024-01-15')->create(['name' => 'Component A']);
    Component::factory()->withInitialAcquisition(null, null, '2024-06-15')->create(['name' => 'Component B']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'purchase_start' => '2024-01-01',
            'purchase_end' => '2024-03-31',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('limiting by quantity range', function () {
    Component::factory()->create(['name' => 'Component A', 'qty' => 5]);
    Component::factory()->create(['name' => 'Component B', 'qty' => 50]);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'quantity_start' => 1,
            'quantity_end' => 10,
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('limiting by minimum quantity range', function () {
    Component::factory()->create(['name' => 'Component A', 'min_amt' => 2]);
    Component::factory()->create(['name' => 'Component B', 'min_amt' => 20]);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'min_quantity_start' => 1,
            'min_quantity_end' => 5,
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('limiting by unit cost range', function () {
    // unit_cost filters against the parent's default_purchase_cost
    // template (see CustomComponentReportController::buildQuery for
    // the rationale on why we don't walk OrderItems here).
    Component::factory()->create(['name' => 'Component A', 'default_purchase_cost' => 10.00]);
    Component::factory()->create(['name' => 'Component B', 'default_purchase_cost' => 500.00]);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'unit_cost_start' => 1,
            'unit_cost_end' => 50,
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('limiting by checkout date range', function () {
    $user = User::factory()->create();
    [$assetA, $assetB] = Asset::factory()->count(2)->create()->all();

    $componentA = Component::factory()->checkedOutToAsset($assetA)->create(['name' => 'Component A']);
    $componentB = Component::factory()->checkedOutToAsset($assetB)->create(['name' => 'Component B']);

    // we'll time travel a bit when firing these events to set the action log entries for testing.
    $this->travel(-30)->days(
        fn () => event(new CheckoutableCheckedOut(
            $componentA,
            $assetA,
            $user,
            '',
            [],
            1,
        ))
    );

    $this->travel(-15)->days(
        fn () => event(new CheckoutableCheckedOut(
            $componentB,
            $assetB,
            $user,
            '',
            [],
            1,
        ))
    );

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'checkout_date_start' => now()->subDays(45)->toDateString(),
            'checkout_date_end' => now()->subDays(20)->toDateString(),
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('limiting by created at range', function () {
    $this->travel(-60)->days(function () {
        Component::factory()->create(['name' => 'Component A']);
    });

    Component::factory()->create(['name' => 'Component B']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'created_start' => now()->subDays(90)->toDateString(),
            'created_end' => now()->subDays(30)->toDateString(),
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('limiting by updated at range', function () {
    $this->travel(-60)->days(function () {
        Component::factory()->create(['name' => 'Component A']);
    });

    Component::factory()->create(['name' => 'Component B']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'last_updated_start' => now()->subDays(90)->toDateString(),
            'last_updated_end' => now()->subDays(30)->toDateString(),
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('limiting by updated before', function () {
    $this->travel(-60)->days(function () {
        Component::factory()->create(['name' => 'Component A']);
    });

    Component::factory()->create(['name' => 'Component B']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'last_updated_before' => 30,
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertDontSeeTextInStreamedResponse('Component B');
});

test('excluding deleted components', function () {
    Component::factory()->create(['name' => 'Deleted Component', 'deleted_at' => now()]);
    Component::factory()->create(['name' => 'Active Component']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'deleted_components' => 'exclude_deleted',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Active Component')
        ->assertDontSeeTextInStreamedResponse('Deleted Component');
});

test('including deleted components', function () {
    Component::factory()->create(['name' => 'Deleted Component', 'deleted_at' => now()]);
    Component::factory()->create(['name' => 'Active Component']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'deleted_components' => 'include_deleted',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Active Component')
        ->assertSeeTextInStreamedResponse('Deleted Component');
});

test('including only deleted components', function () {
    Component::factory()->create(['name' => 'Deleted Component', 'deleted_at' => now()]);
    Component::factory()->create(['name' => 'Active Component']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'deleted_components' => 'only_deleted',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertDontSeeTextInStreamedResponse('Active Component')
        ->assertSeeTextInStreamedResponse('Deleted Component');
});

test('archived component is included by default', function () {
    Component::factory()->archived()->create(['name' => 'Archived Component']);
    Component::factory()->create(['name' => 'Live Component']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Live Component')
        ->assertSeeTextInStreamedResponse('Archived Component');
});

test('exclude archived filters out archived components', function () {
    Component::factory()->archived()->create(['name' => 'Archived Component']);
    Component::factory()->create(['name' => 'Live Component']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'exclude_archived' => '1',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Live Component')
        ->assertDontSeeTextInStreamedResponse('Archived Component');
});

test('archived output column renders yes and no', function () {
    Component::factory()->archived()->create(['name' => 'Archived Row']);
    Component::factory()->create(['name' => 'Live Row']);

    $response = $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'archived' => '1',
        ])
        ->assertOk()
        ->assertCsvHeader();

    $body = $response->streamedContent();
    $this->assertStringContainsString('Archived', $body);
    $this->assertStringContainsString(trans('general.yes'), $body);
    $this->assertStringContainsString(trans('general.no'), $body);
});

test('does not included assignments by default', function () {
    [$assetA, $assetB] = Asset::factory()
        ->count(2)
        ->sequence(
            ['name' => 'Asset 001'],
            ['name' => 'Asset 002'],
        )->create()->all();

    Component::factory()->create(['name' => 'Component A']);
    Component::factory()->checkedOutToAsset($assetA)->create(['name' => 'Component B']);
    Component::factory()->checkedOutToAsset($assetB)->create(['name' => 'Component C']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertDontSeeTextInStreamedResponse([
            trans('admin/hardware/form.name'),
            trans('admin/hardware/form.tag'),
            trans('admin/reports/general.custom_export.asset_company'),
            trans('admin/reports/general.custom_export.asset_serial'),
            trans('admin/hardware/table.checkout_date'),
            trans('general.assigned_quantity'),
        ])
        ->assertSeeTextInStreamedResponse('Component A')
        ->assertSeeTextInStreamedResponse('Component B')
        ->assertSeeTextInStreamedResponse('Component C')
        ->assertDontSeeTextInStreamedResponse('Asset 001')
        ->assertDontSeeTextInStreamedResponse('Asset 002')
        // header + number of components
        ->assertRowCountInStreamedResponse(4);
});

test('can include assignments', function () {
    [$assetA, $assetB] = Asset::factory()
        ->count(2)
        ->sequence(
            ['name' => 'Asset 001'],
            ['name' => 'Asset 002'],
        )->create()->all();

    Component::factory()->create(['name' => 'Component A']);
    Component::factory()->checkedOutToAsset($assetA)->create(['name' => 'Component B']);
    Component::factory()->checkedOutToAsset($assetB)->create(['name' => 'Component C']);

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'include_assignments' => '1',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse([
            trans('admin/hardware/form.name'),
            trans('admin/hardware/form.tag'),
            trans('admin/reports/general.custom_export.asset_company'),
            trans('admin/reports/general.custom_export.asset_serial'),
            trans('admin/hardware/table.checkout_date'),
            trans('general.assigned_quantity'),
        ])
        ->assertSeeTextInStreamedResponse([
            'Component A',
            'Component B',
            'Component C',
            'Asset 001',
            'Asset 002',
        ]);
});

test('custom component report adheres to company scoping for non super users', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create()->all();

    Component::factory()->for($companyA)->create(['name' => 'Company A Component']);
    Component::factory()->for($companyB)->create(['name' => 'Company B Component']);

    $this->actor = User::factory()->canViewReports()->forCompany($companyA)->create();

    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'company' => '1',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Company A Component')
        ->assertDontSeeTextInStreamedResponse('Company B Component');
});

test('custom component report super users can see all components', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create()->all();

    Component::factory()->for($companyA)->create(['name' => 'Company A Component']);
    Component::factory()->for($companyB)->create(['name' => 'Company B Component']);

    $this->actor = User::factory()->superuser()->create();

    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($this->actor)
        ->post(route('reports.custom.component.run'), [
            'component_name' => '1',
            'company' => '1',
        ])
        ->assertOk()
        ->assertCsvHeader()
        ->assertSeeTextInStreamedResponse('Company A Component')
        ->assertSeeTextInStreamedResponse('Company B Component');
});
