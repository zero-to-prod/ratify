<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It is invokable. */
final readonly class IsInvokable implements Expectation
{
    use HoldsValue;
}
