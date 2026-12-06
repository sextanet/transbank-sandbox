<?php

namespace SextaNet\TransbankSandbox\Exceptions;

use RuntimeException;

class SandboxNotEnabled extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The Transbank sandbox is not enabled. Call TransbankSandbox::enable() or fakeSandbox() first.');
    }
}
