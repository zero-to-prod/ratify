<?php

namespace Zerotoprod\Ratify;

/**
 * Finds the file of a class without loading it.
 *
 * @internal
 */
interface Locator
{
    /** The absolute path of the file that declares the class. */
    public function locate(string $class): ?string;
}
