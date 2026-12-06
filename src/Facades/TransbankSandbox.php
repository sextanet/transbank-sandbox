<?php

namespace SextaNet\TransbankSandbox\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \SextaNet\TransbankSandbox\TransbankSandbox
 */
class TransbankSandbox extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \SextaNet\TransbankSandbox\TransbankSandbox::class;
    }
}
