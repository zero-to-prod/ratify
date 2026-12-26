<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It does not implement the interface, which other folders keep to themselves. */
final readonly class MayNotImplement implements Expectation
{
    use HoldsValue;

    public function __construct(public string $value) {}
}
