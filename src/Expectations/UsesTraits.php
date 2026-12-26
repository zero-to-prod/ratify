<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It uses each of the traits. */
final readonly class UsesTraits implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $classes */
    public function __construct(public array $classes) {}
}
