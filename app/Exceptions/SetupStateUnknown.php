<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by Setting::setupCompleted() when the database did not answer, so it
 * cannot tell an installed instance from a fresh one. Callers must fail closed
 * (CheckForSetup answers 503) instead of treating the outage as "not set up",
 * which would reopen the setup wizard on an installed instance.
 */
class SetupStateUnknown extends RuntimeException
{
    //
}
