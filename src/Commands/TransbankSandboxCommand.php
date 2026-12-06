<?php

namespace SextaNet\TransbankSandbox\Commands;

use Illuminate\Console\Command;

class TransbankSandboxCommand extends Command
{
    public $signature = 'transbank-sandbox';

    public $description = 'My command';

    public function handle(): int
    {
        $this->comment('All done');

        return self::SUCCESS;
    }
}
