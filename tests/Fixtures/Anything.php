<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Checker;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Ratify;

/** A tool that checks everything everywhere, or so it says. */
final readonly class Anything implements Checker
{
    public function __construct(private string $name = 'anything', private string $path = '') {}

    public function key(): string
    {
        return $this->name;
    }

    public function reads(): array
    {
        return [Named::class];
    }

    public function canCheck(Expectation $Expectation, Ratify $Ratify): bool
    {
        return true;
    }

    public function looksAt(string $path): bool
    {
        return str_starts_with($path, $this->path);
    }

    public function settings(Ratify $Ratify): array
    {
        return ['path' => $this->path];
    }
}
