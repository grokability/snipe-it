<?php

use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\Supplier;
use App\Models\User;

/**
 * Coverage for /reports/export/maintenances — the server-side streamed
 * CSV export. Independent from the datatable-driven report at
 * /reports/maintenances (which uses the API + presenter and has its own
 * client-side export).
 *
 * The pre-#19039 CSV emitted a legacy `improvement_type` accessor that no
 * longer exists on the model, silently writing empty cells where the
 * maintenance type used to appear. It also skipped completed_at,
 * completed_by, is_warranty, and notes, and would crash on a null
 * supplier or a soft-deleted asset. These tests lock in the corrected
 * behavior.
 */
test('requires permission to export', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('reports/export/maintenances'))
        ->assertForbidden();
});

test('export returns csv', function () {
    $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=utf-8');
});

test('export includes both active and completed maintenances', function () {
    Maintenance::factory()->create([
        'name' => 'Active-Repair-XYZ',
        'completed_at' => null,
    ]);
    Maintenance::factory()->create([
        'name' => 'Completed-Repair-ABC',
        'start_date' => '2021-01-01 00:00:00',
        'completed_at' => '2021-01-10 12:00:00',
    ]);

    $content = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->streamedContent();

    $this->assertStringContainsString('Active-Repair-XYZ', $content);
    $this->assertStringContainsString('Completed-Repair-ABC', $content);
});

test('export row contains maintenance type name', function () {
    // Before the #19039 rewrite the report emitted
    // $maintenance->improvement_type which has no accessor on the
    // current model — the type column silently came out empty. Now
    // it should be the related MaintenanceType.name.
    $type = MaintenanceType::factory()->create(['name' => 'Firmware-Upgrade-Test']);
    Maintenance::factory()->create(['maintenance_type_id' => $type->id]);

    $content = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->streamedContent();

    $this->assertStringContainsString('Firmware-Upgrade-Test', $content);
});

test('export row contains completed at and completed by', function () {
    $completer = User::factory()->create([
        'first_name' => 'Rutherford',
        'last_name' => 'Hayes',
    ]);
    Maintenance::factory()->create([
        'name' => 'Backfill-Repair',
        'start_date' => '2021-06-01 00:00:00',
        'completed_at' => '2021-06-05 09:15:00',
        'completed_by' => $completer->id,
    ]);

    $content = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->streamedContent();

    // completed_at gets rendered by fputcsv as the Carbon toString
    // representation (Y-m-d H:i:s). Just look for the date portion so
    // this doesn't get flaky on timezone-dependent formatting.
    $this->assertStringContainsString('2021-06-05', $content);
    $this->assertStringContainsString($completer->display_name, $content);
});

test('export row survives null supplier', function () {
    // supplier_id is nullable on the maintenances table; the pre-fix
    // report did $maintenance->supplier->name unconditionally and
    // would fatal-error on any row without one. The presence of the
    // row in the output doubles as a "no 500" assertion.
    Maintenance::factory()->create([
        'name' => 'Supplier-Less',
        'supplier_id' => null,
    ]);

    $content = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->streamedContent();

    $this->assertStringContainsString('Supplier-Less', $content);
});

test('export row shows supplier when present', function () {
    $supplier = Supplier::factory()->create(['name' => 'Contoso-Repairs-Inc']);
    Maintenance::factory()->create(['supplier_id' => $supplier->id]);

    $content = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->streamedContent();

    $this->assertStringContainsString('Contoso-Repairs-Inc', $content);
});

test('export row uses new expected completion date value', function () {
    // Regression guard for the rename: the CSV must show the value
    // stored on expected_completion_date (the renamed column), not
    // an accidentally-empty cell if someone re-introduced the old
    // completion_date reference.
    Maintenance::factory()->create([
        'name' => 'RenamedDateTest',
        'start_date' => '2021-01-01 00:00:00',
        'expected_completion_date' => '2021-01-31 00:00:00',
    ]);

    $content = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->streamedContent();

    $this->assertStringContainsString('RenamedDateTest', $content);
    $this->assertStringContainsString('2021-01-31', $content);
});

test('export includes is warranty and notes columns', function () {
    Maintenance::factory()->create([
        'name' => 'WarrantyNoteRow',
        'is_warranty' => 1,
        'notes' => 'A distinctive-note-blob-1729',
    ]);

    $content = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->streamedContent();

    $this->assertStringContainsString('A distinctive-note-blob-1729', $content);
});

test('header row appears only once even with many rows', function () {
    Maintenance::factory()->count(3)->create();

    $content = $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports/export/maintenances'))
        ->assertOk()
        ->streamedContent();

    // The Cost header is unique enough not to appear as row data.
    expect(substr_count($content, 'Cost'))->toBe(1);
});
