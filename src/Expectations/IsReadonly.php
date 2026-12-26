<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It is readonly. */
final readonly class IsReadonly implements Expectation
{
    use HoldsValue;
}
