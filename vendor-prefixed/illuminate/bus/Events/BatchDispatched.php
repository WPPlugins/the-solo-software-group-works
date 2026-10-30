<?php

namespace TSSG\Works\Vendor\Illuminate\Bus\Events;

use TSSG\Works\Vendor\Illuminate\Bus\Batch;

class BatchDispatched
{
    /**
     * Create a new event instance.
     *
     * @param  \TSSG\Works\Vendor\Illuminate\Bus\Batch  $batch  The batch instance.
     */
    public function __construct(
        public Batch $batch,
    ) {
    }
}
