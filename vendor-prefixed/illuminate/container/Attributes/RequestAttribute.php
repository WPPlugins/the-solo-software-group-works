<?php

namespace TSSG\Works\Vendor\Illuminate\Container\Attributes;

use Attribute;
use TSSG\Works\Vendor\Illuminate\Contracts\Container\Container;
use TSSG\Works\Vendor\Illuminate\Contracts\Container\ContextualAttribute;
use ReflectionParameter;

#[Attribute(Attribute::TARGET_PARAMETER)]
class RequestAttribute implements ContextualAttribute
{
    /**
     * Create a new class instance.
     */
    public function __construct(public string $parameter)
    {
    }

    /**
     * Resolve the request attribute.
     *
     * @param  self  $attribute
     * @param  \TSSG\Works\Vendor\Illuminate\Contracts\Container\Container  $container
     * @return mixed
     */
    public static function resolve(self $attribute, Container $container, ReflectionParameter $parameter)
    {
        return $container->make('request')->attributes->get($attribute->parameter);
    }
}
