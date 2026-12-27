<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Tool;

/** A tool that brings values with it. */
final readonly class ToolWithDefaults implements Preset, Tool
{
    /** @param  list<string>  $names */
    public function __construct(private array $names) {}

    public function key(): string
    {
        return 'defaults';
    }

    public function define(): array
    {
        return array_map(fn (string $name): CheckerRule => new CheckerRule($name), $this->names);
    }

    public function reads(): array
    {
        return [Named::class];
    }

    public function settings(Ratify $Ratify): array
    {
        return [];
    }
}
