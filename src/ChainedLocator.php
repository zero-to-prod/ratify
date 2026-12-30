<?php

namespace Zerotoprod\Ratify;

/**
 * Finds a class with the first locator that can, and then with the other.
 *
 * @internal
 */
final readonly class ChainedLocator implements Locator
{
    public function __construct(private Locator $First, private Locator $Second) {}

    public function locate(string $class): ?string
    {
        return $this->First->locate($class) ?? $this->Second->locate($class);
    }
}
