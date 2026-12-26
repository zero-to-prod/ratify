<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It has no public method that is not one of these. */
final readonly class NoPublicMethodsBesides implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $methods */
    public function __construct(public array $methods) {}
}
