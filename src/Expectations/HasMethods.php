<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It has each of the methods. */
final readonly class HasMethods implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $methods */
    public function __construct(public array $methods) {}
}
