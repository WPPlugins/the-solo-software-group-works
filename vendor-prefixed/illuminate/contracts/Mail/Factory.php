<?php

namespace TSSG\Works\Vendor\Illuminate\Contracts\Mail;

interface Factory
{
    /**
     * Get a mailer instance by name.
     *
     * @param  \UnitEnum|string|null  $name
     * @return \TSSG\Works\Vendor\Illuminate\Contracts\Mail\Mailer
     */
    public function mailer($name = null);
}
