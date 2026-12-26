<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It is not of the kind, which other folders keep to themselves. */
final readonly class MayNotBeKind implements Expectation
{
    use HoldsValue;

    public function __construct(public string $value) {}
}
