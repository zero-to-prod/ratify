<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;

/**
 * It may use only these: namespaces, classes, functions, aliases and globs. What PHP itself declares is always allowed. A
 * tool that checks this has to do both.
 */
final readonly class MayUse implements Expectation
{
    use HoldsValue;

    /** @param  list<string>  $names */
    public function __construct(public array $names) {}
}
