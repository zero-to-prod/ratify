<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It has each of the attributes. */
final readonly class HasAttributes implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $classes */
    public function __construct(public array $classes) {}
}
