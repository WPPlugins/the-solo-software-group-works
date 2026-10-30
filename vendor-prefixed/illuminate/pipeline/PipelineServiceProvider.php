<?php

namespace TSSG\Works\Vendor\Illuminate\Pipeline;

use TSSG\Works\Vendor\Illuminate\Contracts\Pipeline\Hub as PipelineHubContract;
use TSSG\Works\Vendor\Illuminate\Contracts\Support\DeferrableProvider;
use TSSG\Works\Vendor\Illuminate\Support\ServiceProvider;

class PipelineServiceProvider extends ServiceProvider implements DeferrableProvider
{
    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton(
            PipelineHubContract::class,
            Hub::class
        );

        $this->app->bind('pipeline', fn ($app) => new Pipeline($app));
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [
            PipelineHubContract::class,
            'pipeline',
        ];
    }
}
