<?php

namespace Zerotoprod\Ratify\Selectors;

use InvalidArgumentException;
use WeakMap;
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
        static $cache = null;
        $cache ??= new WeakMap;

        return $cache[$this] ??= (static function (self $self): array {
            $captures = array_map(fn (Selector $Selector): array => $Selector->captures(), $self->Selectors);

            return array_values(array_intersect(self::union(...$captures), ...$captures));
        })($this);
    }

    /** @return array<string, true> */
    private function captureSet(): array
    {
        static $sets = null;
        $sets ??= new WeakMap;

        return $sets[$this] ??= array_fill_keys($this->captures(), true);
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

        return Pattern::oneAgainst($matched, $this->captureSet());
    }
}
