<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It has no constructor, and inherits none. An enum cannot have one, so it is not asked. */
final readonly class HaveNoConstructor implements Expectation
{
    use HoldsValue;

    public static function appliesTo(): array
    {
        return [Kind::Class_, Kind::Interface_, Kind::Trait_];
    }
}
