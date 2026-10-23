<?php

namespace Tests;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Asset;
use App\Models\Company;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Log;
use RuntimeException;
use Tests\Support\AssertHasActionLogs;
use Tests\Support\AssertsAgainstSlackNotifications;
use Tests\Support\CanSkipTests;
use Tests\Support\CustomTestMacros;
use Tests\Support\InitializesSettings;
use Tests\Support\InteractsWithAuthentication;
use Tests\Support\SeedsShippedSyncAdapters;

abstract class TestCase extends BaseTestCase
{
    use AssertHasActionLogs;
    use AssertsAgainstSlackNotifications;
    use CanSkipTests;
    use CreatesApplication;
    use CustomTestMacros;
    use InitializesSettings;
    use InteractsWithAuthentication;
    use LazilyRefreshDatabase;
    use SeedsShippedSyncAdapters;

    private array $globallyDisabledMiddleware = [
        SecurityHeaders::class,
    ];

    protected function setUp(): void
    {
        $this->guardAgainstMissingEnv();
    
        parent::setUp();
    
        $this->registerCustomMacros();
    
        $this->withoutMiddleware($this->globallyDisabledMiddleware);
    
        $this->initializeSettings();
        $this->seedShippedSyncAdapters();

        // Flush the custom field filter map cache between tests so that
        // dynamically-created custom fields are always picked up fresh.
        Asset::flushCustomFieldFilterMap();

        // Per-request memoization keyed by user id leaks across tests because
        // RefreshDatabase rolls back the DB but not PHP static state. Auto-
        // increment may hand the same id to a different test's user with a
        // different pivot set.
        Company::flushCompanyIdsCache();

        // Sync-adapter instance cache is another static that would hold
        // rolled-back model references between tests otherwise.
        \App\Models\SyncAdapterConfig::flushInstanceCache();
    }

    // ...existing code...

    private function guardAgainstMissingEnv(): void
    {
        if (! file_exists(realpath(__DIR__.'/../').'/.env.testing')) {
            throw new RuntimeException(
                '.env.testing file does not exist. Aborting to avoid wiping your local database.'
            );
        }
    }
}
