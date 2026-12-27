<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** One of the classes. */
final readonly class Named implements Selector
{
    use TakesClasses;

    public static function name(): string
    {
        return 'named';
    }

    public function match(Subject $Subject): ?array
    {
        return $this->matchClass($Subject, isBelow: false);
    }
}
