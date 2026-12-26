<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It has no parent. */
final readonly class ExtendsNothing implements Expectation
{
    use HoldsValue;
}
