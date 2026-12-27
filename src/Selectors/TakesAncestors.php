<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\IncompleteSubject;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnresolvedSubject;

/**
 * A selector of subjects by what one of their lists has. A class may have several that fit, so it captures none.
 *
 * @internal
 */
trait TakesAncestors
{
    use TakesNames;

    public function captures(): array
    {
        return [];
    }

    /**
     * @param  list<string>  $has
     * @param  bool  $mayBeShort  whether what was not found could have added to the list
     * @return array{}|null
     *
     * @throws UnresolvedSubject
     * @throws IncompleteSubject when it does not say whether anything was not found
     */
    private function matchAny(Subject $Subject, array $has, bool $mayBeShort = true): ?array
    {
        foreach ($this->names as $pattern) {
            foreach ($has as $name) {
                if (Pattern::match($pattern, $name) !== null) {
                    return [];
                }
            }
        }

        return $mayBeShort && $Subject->unresolved() !== [] ? throw new UnresolvedSubject($Subject) : null;
    }
}
