<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** What implements one of the interfaces, at any depth. */
final readonly class Implementing implements Selector
{
    use TakesAncestors;

    private const string key = 'implementing';

    public function match(Subject $Subject): ?array
    {
        return $this->matchAny($Subject, $Subject->interfaces);
    }
}
