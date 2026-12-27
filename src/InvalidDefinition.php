<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/** All the mistakes that a definition shows by itself. What depends on the files is in Ratify::problems(). */
final class InvalidDefinition extends InvalidArgumentException
{
    /** @param  non-empty-list<string>  $mistakes */
    public function __construct(public readonly array $mistakes)
    {
        parent::__construct(implode("\n", $mistakes));
    }
}
