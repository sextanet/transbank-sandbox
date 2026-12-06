<?php

namespace SextaNet\TransbankSandbox\Exceptions;

use RuntimeException;

class UnsupportedEndpoint extends RuntimeException
{
    public function __construct(string $method, string $endpoint)
    {
        parent::__construct("The Transbank sandbox does not support {$method} {$endpoint}.");
    }
}
