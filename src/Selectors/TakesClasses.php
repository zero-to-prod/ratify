<?php

namespace Zerotoprod\Ratify\Selectors;

use InvalidArgumentException;
use WeakMap;
use Zerotoprod\Ratify\Subject;

/**
 * A selector of subjects by their own class. It captures the names that all of its patterns have.
 *
 * @internal
 */
trait TakesClasses
{
    use TakesNames;

    public function captures(): array
    {
        static $captures = null;
        $captures ??= new WeakMap;

        return $captures[$this] ??= array_values(array_intersect(...array_map(Pattern::mentions(...), $this->names), ...[$this->mentions()]));
    }

    /** @return array<string, true> */
    private function captureSet(): array
    {
        static $sets = null;
        $sets ??= new WeakMap;

        return $sets[$this] ??= array_fill_keys($this->captures(), true);
    }

    /**
     * @return array<string, string>|null
     *
     * @throws InvalidArgumentException when two patterns capture different values
     */
    private function matchClass(Subject $Subject, bool $isBelow): ?array
    {
        if ($Subject->class === null) {
            return null;
        }

        $matched = [];

        foreach ($this->names as $pattern) {
            $captures = Pattern::match($pattern, $Subject->class, $isBelow);

            if ($captures !== null) {
                $matched[] = $captures;
            }
        }

        return Pattern::oneAgainst($matched, $this->captureSet());
    }
}
