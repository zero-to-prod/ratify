<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** What has one of the classes above it. */
final readonly class Extending implements Selector
{
    use TakesAncestors;

    public static function name(): string
    {
        return 'extending';
    }

    public function match(Subject $Subject): ?array
    {
        return $this->matchAny($Subject, $Subject->parents());
    }
}
