<?php

namespace Tests\Fixtures;

/** A rule for StyleChecker to read. */
final readonly class CheckerRule implements Named
{
    /** @param  array<string, mixed>  $options */
    public function __construct(private string $name, public array $options = []) {}

    public function key(): string
    {
        return $this->name;
    }
}
