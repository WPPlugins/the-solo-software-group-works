<?php

namespace TSSG\Works\Vendor\Illuminate\Support\Traits;

trait Tappable
{
    /**
     * Call the given Closure with this instance then return the instance.
     *
     * @param  (callable($this): mixed)|null  $callback
     * @return ($callback is null ? \TSSG\Works\Vendor\Illuminate\Support\HigherOrderTapProxy<$this> : $this)
     */
    public function tap($callback = null)
    {
        return tssg_works_vendor_tap($this, $callback);
    }
}
