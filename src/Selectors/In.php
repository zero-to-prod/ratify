<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** A class strictly below one of the namespaces. */
final readonly class In implements Selector
{
    use TakesClasses;

    private const string key = 'in';

    public function match(Subject $Subject): ?array
    {
        return $this->matchClass($Subject, isBelow: true);
    }
}
