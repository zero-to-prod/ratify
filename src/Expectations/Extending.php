<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It extends the class. */
final readonly class Extending implements Expectation
{
    use HoldsValue;

    public function __construct(public string $class) {}
}
