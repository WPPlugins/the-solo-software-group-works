<?php

namespace TSSG\Works\Vendor\Illuminate\Events;

use TSSG\Works\Vendor\Illuminate\Contracts\Queue\Factory as QueueFactoryContract;
use TSSG\Works\Vendor\Illuminate\Support\ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton('events', function ($app) {
            return (new Dispatcher($app))->setQueueResolver(function () {
                return app(QueueFactoryContract::class);
            })->setTransactionManagerResolver(function () {
                return app()->bound('db.transactions')
                    ? app('db.transactions')
                    : null;
            });
        });
    }
}
