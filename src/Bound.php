<?php

namespace Zerotoprod\Ratify;

/** One expectation that one subject is held to. */
final readonly class Bound
{
    /** @param  array<string, string>  $captures  what `select` gave each <Name> for this subject */
    public function __construct(public Subject $Subject, public Rule $Rule, public Expectation $Expectation, public array $captures = []) {}
}
