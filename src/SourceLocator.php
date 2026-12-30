<?php

namespace Zerotoprod\Ratify;

/**
 * Finds a class where `namespaces` says it is, without reading every file of the project.
 *
 * @internal
 */
final readonly class SourceLocator implements Locator
{
    /**
     * @param  list<string>  $without  paths from the root that are not read
     */
    public function __construct(private Source $Source, private array $without = []) {}

    public function locate(string $class): ?string
    {
        $class = ltrim($class, '\\');

        if ($this->Source->rootOf($class) === null) {
            return null;
        }

        $path = array_find(
            array_keys(new Place($class, $this->Source)->found()),
            fn (string $path): bool => is_file("{$this->Source->root}/$path")
                && ! array_any($this->without, fn (string $without): bool => $path === $without || str_starts_with($path, "$without/")),
        );

        return $path === null ? null : "{$this->Source->root}/$path";
    }
}
