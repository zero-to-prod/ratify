<?php

namespace Zerotoprod\Ratify;

/** A tool that checks rules. It lists Rule::class, and Coverage::class when it checks that, in reads(). */
interface Adapter extends Tool
{
    /** Whether it checks this expectation of this rule, as it may check one on folders and on nothing else. */
    public function supports(Rule $Rule, Expectation $Expectation): bool;
}
