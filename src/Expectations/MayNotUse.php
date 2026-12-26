<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/** It may use none of these: namespaces, classes, functions, aliases and globs. */
final readonly class MayNotUse implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $names */
    public function __construct(public array $names) {}
}
