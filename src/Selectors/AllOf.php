<?php

namespace Zerotoprod\Ratify\Selectors;

use WeakMap;
use Zerotoprod\Ratify\IncompleteSubject;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnresolvedSubject;

/** What all of them mean, with one value for each name. */
final readonly class AllOf implements HoldsSelectors
{
    use TakesSelectors;

    public static function name(): string
    {
        return 'allOf';
    }

    public function captures(): array
    {
        static $captures = null;
        $captures ??= new WeakMap;

        return $captures[$this] ??= self::union(...array_map(fn (Selector $Selector): array => $Selector->captures(), $this->Selectors));
    }

    /**
     * Those that capture run first. What one mentions and does not capture is then bound to what the others captured, so that
     * the order in which they are written changes nothing. One that says no outweighs one that cannot say.
     */
    public function match(Subject $Subject): ?array
    {
        $captures = [];
        $Unresolved = null;

        foreach ($this->Selectors as $Selector) {
            if ($Selector->captures() === []) {
                continue;
            }

            try {
                $matched = $Selector->match($Subject);
            } catch (UnresolvedSubject|IncompleteSubject $Thrown) {
                $Unresolved = $Thrown;

                continue;
            }

            if ($matched === null) {
                return null;
            }

            foreach ($matched as $name => $value) {
                if (strcasecmp($captures[$name] ??= $value, $value) !== 0) {
                    return null;
                }
            }
        }

        foreach ($this->Selectors as $Selector) {
            $bound = array_diff_key($captures, array_flip($Selector->captures()));

            // It has its answer already.
            if ($Selector->captures() !== [] && array_intersect($Selector->mentions(), array_keys($bound)) === []) {
                continue;
            }

            // What would have given one of its names could not say, so neither can this. Under Not, any name would be a no.
            if ($Unresolved !== null && array_diff(array_intersect($Selector->mentions(), $this->captures()), $Selector->captures(), array_keys($captures)) !== []) {
                continue;
            }

            try {
                if ($Selector->bind($bound)->match($Subject) === null) {
                    return null;
                }
            } catch (UnresolvedSubject|IncompleteSubject $Thrown) {
                $Unresolved = $Thrown;
            }
        }

        if ($Unresolved !== null) {
            throw $Unresolved;
        }

        ksort($captures, SORT_STRING);

        return $captures;
    }
}
