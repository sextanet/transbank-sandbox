<?php

namespace SextaNet\TransbankSandbox;

use Illuminate\Support\Facades\Route;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class TransbankSandboxServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('transbank-sandbox')
            ->hasConfigFile()
            ->hasViews();
    }

    public function packageBooted(): void
    {
        if (! (config('transbank-sandbox.enabled') ?? $this->app->runningUnitTests())) {
            return;
        }

        Route::prefix(config('transbank-sandbox.prefix'))
            ->name('transbank-sandbox.')
            ->group(__DIR__.'/../routes/web.php');
    }
}
