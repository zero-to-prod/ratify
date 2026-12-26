<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\MustAgree;
use Zerotoprod\Ratify\Tool;

/** A tool that reads whatever is Named, and is called what it is told. */
final readonly class Reader implements Tool
{
    use MustAgree;

    public function __construct(private string $name = 'reader') {}

    public function plugins(): array
    {
        return [];
    }

    public function key(): string
    {
        return $this->name;
    }

    public function reads(): array
    {
        return [Named::class];
    }

    public function settings(Architecture $Architecture): array
    {
        return [];
    }

    public function exclusions(): array
    {
        return [];
    }
}
