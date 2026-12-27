<?php

namespace Zerotoprod\Ratify\Selectors;

use InvalidArgumentException;
use Zerotoprod\Ratify\IncompleteSubject;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnresolvedSubject;

/** What any of them means. It captures the names that all of them do. */
final readonly class AnyOf implements HoldsSelectors
{
    use TakesSelectors;

    public static function name(): string
    {
        return 'anyOf';
    }

    public function captures(): array
    {
        $captures = array_map(fn (Selector $Selector): array => $Selector->captures(), $this->Selectors);

        return array_values(array_intersect(self::union(...$captures), ...$captures));
    }

    /**
     * One that says yes outweighs one that cannot say.
     *
     * @throws InvalidArgumentException when two that match capture different values
     */
    public function match(Subject $Subject): ?array
    {
        $matched = [];
        $Unresolved = null;

        foreach ($this->Selectors as $Selector) {
            try {
                $captures = $Selector->match($Subject);
            } catch (UnresolvedSubject|IncompleteSubject $Thrown) {
                $Unresolved = $Thrown;

                continue;
            }

            if ($captures !== null) {
                $matched[] = $captures;
            }
        }

        if ($matched === [] && $Unresolved !== null) {
            throw $Unresolved;
        }

        return Pattern::one($matched, $this->captures());
    }
}
