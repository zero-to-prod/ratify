<?php

namespace Zerotoprod\Ratify;

/**
 * Finds nothing, for a project without the maps of Composer, such as one that is planted for a test.
 *
 * @internal
 */
final readonly class EmptyLocator implements Locator
{
    public function locate(string $class): ?string
    {
        return null;
    }
}
