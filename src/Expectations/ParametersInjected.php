<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** A parameter of a class from one of the namespaces has its attribute. */
final readonly class ParametersInjected implements Expectation
{
    use HoldsValue;

    /** @param  array<string, string>  $inject  the attribute that injects it, by the namespace of the parameter's class */
    public function __construct(public array $inject) {}
}
