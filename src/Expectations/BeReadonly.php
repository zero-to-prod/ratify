<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It is readonly. */
final readonly class BeReadonly implements Expectation
{
    use HoldsValue;

    public static function appliesTo(): array
    {
        return [Kind::Class_];
    }
}
