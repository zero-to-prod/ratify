<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It has no constructor. */
final readonly class HasNoConstructor implements Expectation
{
    use HoldsValue;
}
