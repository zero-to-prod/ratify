<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\Expectation;

/** How StyleChecker takes a check of an expectation that it does not know. */
interface CheckerCheck extends Contribution
{
    /** @return class-string<Expectation> */
    public function checks(): string;

    /** @param  string|false  $docblock  that of the class */
    public function isBroken(Expectation $Expectation, string|false $docblock): bool;
}
