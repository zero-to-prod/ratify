<?php

namespace Zerotoprod\Ratify;

/** Where a tool looks, for its looksAt(): files or folders from the root, and those of them that it skips. So that every tool takes the same path for the same place. */
final readonly class Paths
{
    /**
     * @param  list<string>  $in  '' or '.' is the root
     * @param  list<string>  $skipping
     */
    public function __construct(public array $in, public array $skipping = []) {}

    /** @param  string  $path  a file, from the root */
    public function contains(string $path): bool
    {
        $isIn = fn (string $place): bool => Place::isWithin($path, Place::path($place));

        return array_any($this->in, $isIn) && ! array_any($this->skipping, $isIn);
    }

    /** @return array{in: list<string>, skipping: Exclusion} for its settings() */
    public function settings(): array
    {
        return ['in' => $this->in, 'skipping' => new Exclusion($this->skipping)];
    }
}
