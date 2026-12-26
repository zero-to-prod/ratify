<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** Its name does not have the suffix, which other folders keep to themselves. */
final readonly class MayNotHaveSuffix implements Expectation
{
    use HoldsValue;

    public function __construct(public string $value) {}
}
