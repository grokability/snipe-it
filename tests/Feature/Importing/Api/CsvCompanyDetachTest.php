<?php

namespace Tests\Feature\Importing\Api;

use App\Importer\LicenseImporter;
use App\Models\Company;
use App\Models\License;
use App\Models\User;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-rmrf-3fqg-83xm. A company-scoped user
 * with `import` permission could clear `company_id` on existing items
 * by importing a CSV with an empty Company cell in update mode. The
 * importer wrote null directly, which under FMCS + floater mode
 * detached the record so other companies could read it.
 *
 * Fix lives in ItemImporter::sanitizeItemForStoring and routes a
 * present-but-empty Company cell through Company::getIdForCurrentUser,
 * which remaps null to the caller's own company for non-superusers.
 * Superusers keep the null (intentional detach).
 */
class CsvCompanyDetachTest extends TestCase
{
    public function test_sanitize_remaps_null_company_id_to_actor_company_for_non_superuser(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->enableFloaterMode();

        $companyA = Company::factory()->create();
        $importer = $companyA->users()->save(User::factory()->canImport()->make());
        $this->actingAs($importer);

        $license = License::factory()->for($companyA)->create();

        $importerService = new LicenseImporter('dummy.csv');
        $this->setItemProperty($importerService, ['name' => 'Updated', 'company_id' => null]);

        $sanitized = $this->invokeSanitize($importerService, $license, updating: true);

        $this->assertArrayHasKey('company_id', $sanitized);
        $this->assertSame(
            $companyA->id,
            $sanitized['company_id'],
            'A blank Company cell from a company-scoped actor must remap to the actor own company.',
        );
    }

    public function test_sanitize_does_not_remap_to_actor_company_for_superuser(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->enableFloaterMode();

        $actorCompany = Company::factory()->create();
        $superuser = $actorCompany->users()->save(User::factory()->superuser()->make());
        $this->actingAs($superuser);

        $license = License::factory()->create();

        $importerService = new LicenseImporter('dummy.csv');
        $this->setItemProperty($importerService, ['name' => 'Updated', 'company_id' => null]);

        $sanitized = $this->invokeSanitize($importerService, $license, updating: true);

        $this->assertArrayHasKey('company_id', $sanitized);
        $this->assertNotSame(
            $actorCompany->id,
            $sanitized['company_id'],
            'A superuser must not be auto-coerced to their actor company when they submit a blank Company cell. Detach is the superuser-intentional outcome.',
        );
    }

    public function test_sanitize_leaves_company_id_untouched_when_preserve_blanks_is_on(): void
    {
        // The "Skip updating fields with blank cells" option
        // (`rejectEmptyOnUpdate=true`) must drop the null company_id
        // from the sanitized payload entirely so the existing DB value
        // is preserved. The null-remap guard must not resurrect a
        // detach-remap under preserve-blanks.
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->enableFloaterMode();

        $companyA = Company::factory()->create();
        $importer = $companyA->users()->save(User::factory()->canImport()->make());
        $this->actingAs($importer);

        $license = License::factory()->for($companyA)->create();

        $importerService = new LicenseImporter('dummy.csv');
        $importerService->setRejectEmptyOnUpdate(true);
        $this->setItemProperty($importerService, ['name' => 'Updated', 'company_id' => null]);

        $sanitized = $this->invokeSanitize($importerService, $license, updating: true);

        $this->assertArrayNotHasKey(
            'company_id',
            $sanitized,
            'preserve-blanks must drop the null company_id so the existing DB value is preserved.',
        );
    }

    public function test_sanitize_passes_valid_company_id_through_unchanged(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $companyA = Company::factory()->create();
        $importer = $companyA->users()->save(User::factory()->canImport()->make());
        $this->actingAs($importer);

        $license = License::factory()->for($companyA)->create();

        $importerService = new LicenseImporter('dummy.csv');
        $this->setItemProperty($importerService, ['name' => 'Updated', 'company_id' => $companyA->id]);

        $sanitized = $this->invokeSanitize($importerService, $license, updating: true);

        $this->assertSame(
            $companyA->id,
            $sanitized['company_id'],
            'A valid company_id must pass through sanitize unchanged.',
        );
    }

    private function setItemProperty(LicenseImporter $importer, array $item): void
    {
        $reflection = new \ReflectionProperty($importer, 'item');
        $reflection->setValue($importer, $item);
    }

    private function invokeSanitize(LicenseImporter $importer, License $license, bool $updating): array
    {
        $method = new \ReflectionMethod($importer, 'sanitizeItemForStoring');

        return $method->invoke($importer, $license, $updating);
    }
}
