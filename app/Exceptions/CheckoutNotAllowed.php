<?php

namespace App\Exceptions;

use Exception;

class CheckoutNotAllowed extends Exception
{
    public function __construct(private $errorMessage = null)
    {
        parent::__construct($this->errorMessage);
    }

    public function __toString()
    {
        return is_null($this->errorMessage) ? 'A checkout is not allowed under these circumstances' : $this->errorMessage;
    }
}
