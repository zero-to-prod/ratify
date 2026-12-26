<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** Nothing but these may use it. With none, nothing may. */
final readonly class UsedOnlyBy implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $names */
    public function __construct(public array $names) {}
}
