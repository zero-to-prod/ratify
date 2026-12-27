<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It is invokable, by an `__invoke()` that is written in it or inherited. */
final readonly class BeInvokable implements Expectation
{
    use HoldsValue;

    public static function appliesTo(): array
    {
        return Kind::cases();
    }
}
