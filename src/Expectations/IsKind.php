<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It is a `class`, an `enum`, a `string enum`, a `trait` or an `interface`. */
final readonly class IsKind implements Expectation
{
    use HoldsValue;

    public function __construct(public string $kind) {}
}
