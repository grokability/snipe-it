<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\DeleteLicenseTool;
use App\Models\License;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\TestCase;

class DeleteLicenseToolTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->deleteLicenses()->create());
    }

    private function handle(array $args): ResponseFactory
    {
        return (new DeleteLicenseTool)->handle(new Request($args));
    }

    public function test_deletes_license_by_id()
    {
        $license = License::factory()->create();

        $content = $this->handle(['id' => $license->id])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertSoftDeleted('licenses', ['id' => $license->id]);
    }

    public function test_deletes_license_by_name()
    {
        $license = License::factory()->create(['name' => 'Delete By Name License']);

        $content = $this->handle(['name' => 'Delete By Name License'])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertSoftDeleted('licenses', ['id' => $license->id]);
    }

    public function test_response_includes_name()
    {
        $license = License::factory()->create(['name' => 'Named License']);

        $content = $this->handle(['id' => $license->id])->getStructuredContent();

        $this->assertEquals('Named License', $content['name']);
    }

    public function test_returns_error_when_not_found()
    {
        $this->assertTrue($this->handle(['id' => 999999])->responses()->first()->isError());
    }

    public function test_returns_error_when_seats_are_assigned()
    {
        $license = License::factory()->create(['seats' => 3, 'reassignable' => true]);
        $user = User::factory()->create();

        $seat = $license->freeSeat();
        $seat->assigned_to = $user->id;
        $seat->save();

        $response = $this->handle(['id' => $license->id]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertNotSoftDeleted('licenses', ['id' => $license->id]);
    }

    public function test_returns_error_when_user_lacks_permission()
    {
        $license = License::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->assertTrue($this->handle(['id' => $license->id])->responses()->first()->isError());
        $this->assertNotSoftDeleted('licenses', ['id' => $license->id]);
    }

    /**
     * Dry-run preview must not act as a search oracle
     * on `licenses.serial` for callers without `viewKeys`.
     */
    public function test_dry_run_search_on_serial_does_not_match_for_a_user_without_view_keys()
    {
        $secret = 'MARKER-serial-' . uniqid();
        License::factory()->create([
            'name' => 'LicA',
            'serial' => $secret,
        ]);

        // licenses.view + delete, but NOT licenses.keys / create / edit.
        // viewKeys false. Delete alone is enough to satisfy the tool's
        // auth gate at the top of handle().
        $this->actingAs(User::factory()->viewLicenses()->deleteLicenses()->create());

        $content = $this->handle([
            'search' => $secret,
            'dry_run' => true,
        ])->getStructuredContent();

        $this->assertSame(0, $content['total_matched']);
        $this->assertSame([], $content['sample_rows']);
    }

    public function test_dry_run_filter_on_serial_does_not_match_for_a_user_without_view_keys()
    {
        // Same oracle shape through the `filter` key (the tool accepts
        // both `filter` and `search`, with `filter` winning when both
        // are present).
        $secret = 'MARKER-serial-' . uniqid();
        License::factory()->create([
            'name' => 'LicA',
            'serial' => $secret,
        ]);

        $this->actingAs(User::factory()->viewLicenses()->deleteLicenses()->create());

        $content = $this->handle([
            'filter' => $secret,
            'dry_run' => true,
        ])->getStructuredContent();

        $this->assertSame(0, $content['total_matched']);
        $this->assertSame([], $content['sample_rows']);
    }

    public function test_dry_run_search_still_matches_the_license_name()
    {
        // Positive regression: narrowing the search to the non-serial
        // columns must preserve legitimate name / notes matching.
        License::factory()->create([
            'name' => 'VISIBLE-NAME-match',
            'serial' => 'unrelated',
        ]);

        $this->actingAs(User::factory()->viewLicenses()->deleteLicenses()->create());

        $content = $this->handle([
            'search' => 'VISIBLE-NAME-match',
            'dry_run' => true,
        ])->getStructuredContent();

        $this->assertSame(1, $content['total_matched']);
    }

    public function test_dry_run_search_on_serial_matches_for_a_user_with_view_keys()
    {
        // Positive regression: a caller with `licenses.keys` is the
        // documented audience for serial access. The tool keeps the
        // full `TextSearch` behaviour for them.
        $secret = 'MARKER-serial-' . uniqid();
        License::factory()->create([
            'name' => 'LicA',
            'serial' => $secret,
        ]);

        $this->actingAs(
            User::factory()->viewLicenses()->viewKeysLicenses()->deleteLicenses()->create(),
        );

        $content = $this->handle([
            'search' => $secret,
            'dry_run' => true,
        ])->getStructuredContent();

        $this->assertSame(1, $content['total_matched']);
    }
}
