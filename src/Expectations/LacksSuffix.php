<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** Its name does not end with this. */
final readonly class LacksSuffix implements Expectation
{
    use HoldsValue;

    public function __construct(public string $suffix) {}
}
