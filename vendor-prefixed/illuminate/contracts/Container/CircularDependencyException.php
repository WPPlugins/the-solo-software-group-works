<?php

namespace TSSG\Works\Vendor\Illuminate\Contracts\Container;

use Exception;
use TSSG\Works\Vendor\Psr\Container\ContainerExceptionInterface;

class CircularDependencyException extends Exception implements ContainerExceptionInterface
{
    //
}
