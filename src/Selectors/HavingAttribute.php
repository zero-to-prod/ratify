<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** What has one of the attributes written on it. */
final readonly class HavingAttribute implements Selector
{
    use TakesAncestors;

    public static function name(): string
    {
        return 'havingAttribute';
    }

    public function match(Subject $Subject): ?array
    {
        return $this->matchAny($Subject, $Subject->attributes(), mayBeShort: false);
    }
}
