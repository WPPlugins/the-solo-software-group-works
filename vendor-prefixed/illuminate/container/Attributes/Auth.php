<?php

namespace TSSG\Works\Vendor\Illuminate\Container\Attributes;

use Attribute;
use TSSG\Works\Vendor\Illuminate\Contracts\Container\Container;
use TSSG\Works\Vendor\Illuminate\Contracts\Container\ContextualAttribute;
use UnitEnum;

#[Attribute(Attribute::TARGET_PARAMETER)]
class Auth implements ContextualAttribute
{
    /**
     * Create a new class instance.
     */
    public function __construct(public UnitEnum|string|null $guard = null)
    {
    }

    /**
     * Resolve the authentication guard.
     *
     * @param  self  $attribute
     * @param  \TSSG\Works\Vendor\Illuminate\Contracts\Container\Container  $container
     * @return \TSSG\Works\Vendor\Illuminate\Contracts\Auth\Guard|\TSSG\Works\Vendor\Illuminate\Contracts\Auth\StatefulGuard
     */
    public static function resolve(self $attribute, Container $container)
    {
        return $container->make('auth')->guard($attribute->guard);
    }
}
