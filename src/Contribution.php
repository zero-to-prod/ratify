<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/** A value for a tool to read. Its class is the point it is given to. */
interface Contribution extends Plugin
{
    /** Unique within its class. Errors and exemptions call it this. */
    public function key(): string;

    /**
     * One of all that have one key. It may add, but never loosen, and gives the same for any order. MustAgree is the default.
     *
     * @param  non-empty-list<static>  $given
     *
     * @throws InvalidArgumentException when they cannot be one, with the reason. PluginSet adds who brought each
     */
    public static function combine(array $given): static;
}
