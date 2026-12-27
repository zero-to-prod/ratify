<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It is readonly. */
final readonly class IsReadonly implements Expectation
{
    use HoldsValue;

    public static function kinds(): array
    {
        return [Kind::Class_];
    }
}
