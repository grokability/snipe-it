<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by the pivot sync methods on User when the acting user is not
 * permitted to leave the target user with an empty `company_user`
 * membership. Carries the translation key the caller should surface
 * back to the user so every write surface (web forms, REST, MCP)
 * renders the same error copy without re-implementing the gate.
 */
class CannotMakeFloaterException extends RuntimeException
{
    public function __construct(public readonly string $translationKey)
    {
        parent::__construct('Actor cannot leave the target user with an empty company membership: '.$translationKey);
    }
}
