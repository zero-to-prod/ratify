<?php

namespace Zerotoprod\Ratify;

use LogicException;

/** A rule depends on something of a subject that the tool which made it did not say. That is a mistake in the tool, and not a no. */
final class IncompleteSubject extends LogicException
{
    public function __construct(public readonly Subject $Subject, public readonly string $what)
    {
        parent::__construct(($Subject->class ?? $Subject->path)." is a Subject without its $what, which a rule depends on. Say [] when it has none.");
    }
}
