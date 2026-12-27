<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\HoldsData;

/**
 * An expectation that is its properties, which have to be what its constructor was given. It leaves kinds() to say, and for one from outside
 * the package name(), which begins with its vendor or tool.
 */
trait HoldsValue
{
    use HoldsData;

    /** That of its class. */
    public static function name(): string
    {
        return lcfirst(substr((string) strrchr('\\'.static::class, '\\'), 1));
    }

    public static function slot(): string
    {
        return static::name();
    }

    public function contradicts(Expectation $Other): bool
    {
        return false;
    }
}
