<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\MustAgree;

/** A rule for Checker to read. */
final readonly class CheckerRule implements Named
{
    use MustAgree;

    /** @param  array<string, mixed>  $options */
    public function __construct(private string $name, public array $options = []) {}

    public function plugins(): array
    {
        return [];
    }

    public function key(): string
    {
        return $this->name;
    }
}
