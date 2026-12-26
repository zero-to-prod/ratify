<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It does not extend the class, which other folders keep to themselves. */
final readonly class MayNotExtend implements Expectation
{
    use HoldsValue;

    public function __construct(public string $value) {}
}
