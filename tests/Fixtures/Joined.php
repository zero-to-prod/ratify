<?php

namespace Tests\Fixtures;

/** One that combines by adding. */
final readonly class Joined implements Named
{
    /** @param  list<string>  $names */
    public function __construct(public array $names) {}

    public function plugins(): array
    {
        return [];
    }

    public function key(): string
    {
        return 'joined';
    }

    public static function combine(array $given): static
    {
        $names = array_unique(array_merge(...array_map(fn (self $Joined): array => $Joined->names, $given)));
        sort($names);

        return new self($names);
    }
}
