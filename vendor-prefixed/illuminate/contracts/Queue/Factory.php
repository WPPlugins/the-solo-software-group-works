<?php

namespace TSSG\Works\Vendor\Illuminate\Contracts\Queue;

interface Factory
{
    /**
     * Resolve a queue connection instance.
     *
     * @param  \UnitEnum|string|null  $name
     * @return \TSSG\Works\Vendor\Illuminate\Contracts\Queue\Queue
     */
    public function connection($name = null);
}
