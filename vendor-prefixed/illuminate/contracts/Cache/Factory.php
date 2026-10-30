<?php

namespace TSSG\Works\Vendor\Illuminate\Contracts\Cache;

interface Factory
{
    /**
     * Get a cache store instance by name.
     *
     * @param  \UnitEnum|string|null  $name
     * @return \TSSG\Works\Vendor\Illuminate\Contracts\Cache\Repository
     */
    public function store($name = null);
}
