<?php

namespace Tests\Unit\Support;

use Tests\TestCase as ApplicationTestCase;

/** Exercise cleanup against temporary upload roots without booting a database-backed test. */
class UploadCleanupHarness extends ApplicationTestCase
{
    public function runCleanup(): void
    {
        parent::tearDown();
    }
}
