<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It is final. */
final readonly class IsFinal implements Expectation
{
    use HoldsValue;
}
