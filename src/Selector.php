<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/**
 * Says which subjects are meant. One of a project's own must put into jsonSerialize() all that match() depends on, under its
 * class name as the key.
 */
interface Selector extends Bindable
{
    /** @return list<string> the names that every match gives a value */
    public function captures(): array;

    /**
     * @return array<string, string>|null the captures, or null when it does not match
     *
     * @throws UnresolvedSubject when the answer depends on an ancestor that was not found
     * @throws InvalidArgumentException when two patterns or branches capture different values
     */
    public function match(Subject $Subject): ?array;
}
