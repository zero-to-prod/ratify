<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** What uses one of the traits, itself or by what is above it. */
final readonly class UsingTrait implements Selector
{
    use TakesAncestors;

    private const string key = 'usingTrait';

    public function match(Subject $Subject): ?array
    {
        return $this->matchAny($Subject, $Subject->traits);
    }
}
