<?php

namespace TSSG\Works\Vendor\Illuminate\Events;

use Closure;

if (! function_exists('TSSG\Works\Vendor\Illuminate\Events\queueable')) {
    /**
     * Create a new queued Closure event listener.
     *
     * @param  \Closure  $closure
     */
    function queueable(Closure $closure): QueuedClosure
    {
        return new QueuedClosure($closure);
    }
}
