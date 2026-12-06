<?php

namespace SextaNet\TransbankSandbox\Exceptions;

use RuntimeException;

class UnknownToken extends RuntimeException
{
    public function __construct(string $token)
    {
        parent::__construct("The Transbank sandbox does not know the token [{$token}].");
    }
}
