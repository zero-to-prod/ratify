<?php

namespace Zerotoprod\Ratify;

/** A value that a definition is given: a tool, or something for a tool to read. Its class is the point it is given to. */
interface Contribution
{
    /** Unique within its class. What tells it from another with the same key is in its public properties, or in its jsonSerialize(), as that is what is compared. One given twice counts once, and two that differ are refused. */
    public function key(): string;
}
