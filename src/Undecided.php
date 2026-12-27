<?php

namespace Zerotoprod\Ratify;

/** A rule of which it cannot be said whether, or how, it is asked of a subject. It is not a pass. */
final readonly class Undecided
{
    public function __construct(public Subject $Subject, public string $rule, public string $message) {}
}
