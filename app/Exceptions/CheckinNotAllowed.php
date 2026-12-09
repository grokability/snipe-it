<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown by model helpers that perform a checkin under a transaction +
 * lockForUpdate when the locked snapshot shows the request cannot be
 * satisfied: the pivot row was deleted in parallel, or the requested
 * quantity is outside [1, locked assigned_qty]. Callers (REST API, web
 * controller, MCP tool) catch this and translate into their own
 * response shape. $max carries the current server-authoritative
 * assigned_qty on the "qty out of range" path so callers can build an
 * accurate error message against the locked value, not the stale
 * pre-transaction snapshot.
 */
class CheckinNotAllowed extends Exception
{
    public function __construct(string $message, public readonly ?int $max = null)
    {
        parent::__construct($message);
    }
}
