<?php

namespace TSSG\Works\Vendor\Illuminate\Contracts\Concurrency;

use TSSG\Works\Vendor\Carbon\CarbonInterval;
use Closure;
use TSSG\Works\Vendor\Illuminate\Support\Defer\DeferredCallback;

interface Driver
{
    /**
     * Run the given tasks concurrently and return an array containing the results.
     */
    public function run(Closure|array $tasks, CarbonInterval|int|null $timeout = null): array;

    /**
     * Defer the execution of the given tasks.
     */
    public function defer(Closure|array $tasks): DeferredCallback;
}
