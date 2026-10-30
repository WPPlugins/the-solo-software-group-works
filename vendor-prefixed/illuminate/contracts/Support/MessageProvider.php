<?php

namespace TSSG\Works\Vendor\Illuminate\Contracts\Support;

interface MessageProvider
{
    /**
     * Get the messages for the instance.
     *
     * @return \TSSG\Works\Vendor\Illuminate\Contracts\Support\MessageBag
     */
    public function getMessageBag();
}
