<?php

namespace App\Exceptions;

use Exception;

class CheckoutNotAllowed extends Exception
{
    private $errorMessage;

    public function __construct($errorMessage = null)
    {
        $this->errorMessage = $errorMessage;

        parent::__construct($errorMessage);
    }

    public function __toString(): string
    {
        return (string) ($this->errorMessage ?? 'A checkout is not allowed under these circumstances');
    }
}
