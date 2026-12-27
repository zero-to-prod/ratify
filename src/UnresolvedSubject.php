<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/** What is above a subject is not all known, so that whether it is meant cannot be said. */
final class UnresolvedSubject extends InvalidArgumentException
{
    public function __construct(public readonly Subject $Subject)
    {
        $named = $Subject->class ?? 'An anonymous class';
        $path = $Subject->path === '' ? '' : " in $Subject->path";

        parent::__construct("$named$path has ancestors that were not found: ".implode(', ', $Subject->unresolved()).'.');
    }
}
