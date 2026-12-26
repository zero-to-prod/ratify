<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** Parameters with the attributes come in this order. */
final readonly class ParametersOrdered implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $attributes */
    public function __construct(public array $attributes) {}
}
