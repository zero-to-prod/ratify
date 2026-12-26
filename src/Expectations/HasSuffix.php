<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** Its name ends with this. */
final readonly class HasSuffix implements Expectation
{
    use HoldsValue;

    public function __construct(public string $suffix) {}
}
