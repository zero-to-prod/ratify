<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;
use Throwable;

/** A file that is not there or does not parse. Reading part of it would quietly select less. */
final class UnreadableFile extends InvalidArgumentException
{
    public function __construct(public readonly string $path, ?Throwable $previous = null)
    {
        parent::__construct(rtrim("$path cannot be read. ".$previous?->getMessage()), previous: $previous);
    }
}
