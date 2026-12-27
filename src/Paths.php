<?php

namespace Zerotoprod\Ratify;

/** Where a tool looks, for its reaches(): files or folders from the root, and those of them that it skips. So that every tool takes the same path for the same place. */
final readonly class Paths
{
    /**
     * @param  list<string>  $paths  '' or '.' is the root
     * @param  list<string>  $skip
     */
    public function __construct(public array $paths, public array $skip = []) {}

    /** @param  string  $path  a file, from the root */
    public function reach(string $path): bool
    {
        $isIn = fn (string $place): bool => Place::isWithin($path, Place::path($place));

        return array_any($this->paths, $isIn) && ! array_any($this->skip, $isIn);
    }

    /** @return array{paths: list<string>, skip: Exclusion} for its settings() */
    public function settings(): array
    {
        return ['paths' => $this->paths, 'skip' => new Exclusion($this->skip)];
    }
}
