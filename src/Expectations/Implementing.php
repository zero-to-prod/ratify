<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It implements the interface. */
final readonly class Implementing implements Expectation
{
    use HoldsValue;

    public function __construct(public string $class) {}
}
