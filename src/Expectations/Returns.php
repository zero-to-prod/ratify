<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** What it returns has this type. */
final readonly class Returns implements Expectation
{
    use HoldsValue;

    public function __construct(public string $type) {}
}
