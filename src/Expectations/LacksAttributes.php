<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It has none of the attributes. */
final readonly class LacksAttributes implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $classes */
    public function __construct(public array $classes) {}
}
