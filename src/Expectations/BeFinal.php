<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It is final. */
final readonly class BeFinal implements Expectation
{
    use HoldsValue;

    public static function appliesTo(): array
    {
        return [Kind::Class_];
    }
}
