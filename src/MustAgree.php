<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/** The default combine() of a Contribution: one given twice counts once, and two that differ are refused. */
trait MustAgree
{
    /**
     * @param  non-empty-list<static>  $given
     *
     * @throws InvalidArgumentException when two differ
     */
    public static function combine(array $given): static
    {
        array_all($given, fn (self $Other): bool => PluginSet::agree($given[0], $Other)) || throw new InvalidArgumentException('They differ, and must agree.');

        return $given[0];
    }
}
