<?php

namespace Tests\Feature\Licenses\Ui;

use App\Models\Category;
use App\Models\License;
use App\Models\Supplier;
use App\Models\User;
use League\Csv\Reader;
use Tests\TestCase;

class ExportLicensesCsvTest extends TestCase
{
    public function test_csv_export_masks_serial_for_users_without_view_keys_permission(): void
    {
        $license = License::factory()->create([
            'name' => 'Definitely a real license',
            'serial' => 'SECRET-PRODUCT-KEY-DO-NOT-LEAK',
        ]);

        $viewOnly = User::factory()->viewLicenses()->create();

        $this->actingAs($viewOnly)
            ->get(route('licenses.export'))
            ->assertOk()
            ->assertSeePairsInStreamedResponse([
                'Name' => $license->name,
                // League CSV's EscapeFormula prepends a backtick to values starting with
                // characters Excel would parse as formula triggers (=+-@). The mask itself
                // is License::PRODUCT_KEY_MASK ("------------"), which trips the leading-`-`
                // rule, so what actually lands in the CSV cell is "`------------".
                'Serial Number' => '`'.License::PRODUCT_KEY_MASK,
            ])
            ->assertDontSeeTextInStreamedResponse('SECRET-PRODUCT-KEY-DO-NOT-LEAK');
    }

    public function test_csv_export_emits_real_serial_for_users_with_view_keys_permission(): void
    {
        $license = License::factory()->create([
            'name' => 'Definitely a real license',
            'serial' => 'SECRET-PRODUCT-KEY-VISIBLE',
        ]);

        $keyHolder = User::factory()->viewLicenses()->viewKeysLicenses()->create();

        $this->actingAs($keyHolder)
            ->get(route('licenses.export'))
            ->assertOk()
            ->assertSeePairsInStreamedResponse([
                'Name' => $license->name,
                'Serial Number' => 'SECRET-PRODUCT-KEY-VISIBLE',
            ]);
    }

    public function test_csv_export_emits_real_serial_for_users_with_edit_permission(): void
    {
        // viewKeys grants on any of licenses.keys, licenses.create, or licenses.edit,
        // so this branch has to be pinned too. Otherwise a future refactor could
        // regress `edit` users into the masked branch.
        $license = License::factory()->create([
            'name' => 'Real license',
            'serial' => 'EDIT-USER-SHOULD-SEE-THIS',
        ]);

        $editor = User::factory()->viewLicenses()->editLicenses()->create();

        $this->actingAs($editor)
            ->get(route('licenses.export'))
            ->assertOk()
            ->assertSeePairsInStreamedResponse([
                'Name' => $license->name,
                'Serial Number' => 'EDIT-USER-SHOULD-SEE-THIS',
            ]);
    }

    public function test_csv_export_emits_real_serial_for_superuser(): void
    {
        $license = License::factory()->create([
            'name' => 'Real license',
            'serial' => 'SUPERUSER-SHOULD-SEE-THIS',
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('licenses.export'))
            ->assertOk()
            ->assertSeePairsInStreamedResponse([
                'Name' => $license->name,
                'Serial Number' => 'SUPERUSER-SHOULD-SEE-THIS',
            ]);
    }

    public function test_csv_export_includes_license_name_column(): void
    {
        $license = License::factory()->create([
            'name' => 'Microsoft Office',
            'license_name' => 'Jane Doe',
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('licenses.export'))
            ->assertOk()
            ->assertSeePairsInStreamedResponse([
                'Name' => $license->name,
                'Licensed To' => 'Jane Doe',
            ]);
    }

    public function test_csv_export_includes_requestable_column(): void
    {
        $requestable = License::factory()->create([
            'name' => 'Can be requested',
            'requestable' => true,
        ]);

        $notRequestable = License::factory()->create([
            'name' => 'Cannot be requested',
            'requestable' => false,
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('licenses.export'))
            ->assertOk()
            ->assertSeePairsInStreamedResponse([
                'Name' => $requestable->name,
                'Requestable' => 'Yes',
            ])
            ->assertSeePairsInStreamedResponse([
                'Name' => $notRequestable->name,
                'Requestable' => 'No',
            ]);
    }

    public function test_csv_export_formula_escapes_license_name_column(): void
    {
        // license_name is a free-form user-entered string, so it's a CWE-1236 sink
        // just like name / notes / email. League\Csv\EscapeFormula prepends a
        // backtick to any cell starting with =, +, -, or @. Pin that the new
        // column runs through the same escape path as every other data value.
        $license = License::factory()->create([
            'name' => 'Formula injection probe',
            'license_name' => '=SUM(1+1)',
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('licenses.export'))
            ->assertOk()
            ->assertSeePairsInStreamedResponse([
                'Name' => $license->name,
                'Licensed To' => '`=SUM(1+1)',
            ]);
    }

    public function test_csv_export_emits_header_row_only_once_when_rows_exceed_chunk_size(): void
    {
        $sharedAdmin = User::factory()->superuser()->create();
        $sharedCategory = Category::factory()->create();
        $sharedSupplier = Supplier::factory()->create();

        License::factory()->count(501)->create([
            'created_by' => $sharedAdmin->id,
            'category_id' => $sharedCategory->id,
            'supplier_id' => $sharedSupplier->id,
        ]);

        $response = $this->actingAs($sharedAdmin)
            ->get(route('licenses.export'))
            ->assertOk();

        $records = collect(Reader::createFromString($response->streamedContent())->getRecords());
        $headerRowCount = $records->filter(fn ($row) => ($row[0] ?? null) === 'id')->count();

        $this->assertSame(1, $headerRowCount, "Header row repeated {$headerRowCount}x; expected once.");
    }
}
