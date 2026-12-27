<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/**
 * Says which subjects are meant. One of a project's own must put into jsonSerialize() all that match() depends on, under its
 * name() as the key, which HoldsData does, and ask a Subject for its lists by method, so that what a tool did not say is not taken for a no.
 */
interface Selector extends Bindable
{
    /** Its key in the JSON. No two share it, so one from elsewhere begins with its vendor or tool. */
    public static function name(): string;

    /** @return list<string> the names that every match gives a value */
    public function captures(): array;

    /**
     * @return array<string, string>|null the captures, or null when it does not match
     *
     * @throws UnresolvedSubject when the answer depends on an ancestor that was not found
     * @throws IncompleteSubject when it depends on what a tool did not say
     * @throws InvalidArgumentException when two patterns or branches capture different values
     */
    public function match(Subject $Subject): ?array;
}
