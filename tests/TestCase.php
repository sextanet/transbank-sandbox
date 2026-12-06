<?php

namespace SextaNet\TransbankSandbox\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use SextaNet\TransbankSandbox\TransbankSandboxServiceProvider;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            TransbankSandboxServiceProvider::class,
        ];
    }
}
