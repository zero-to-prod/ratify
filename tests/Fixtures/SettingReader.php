<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Tool;

/** A tool that reads settings, and does not say where it looks. */
final readonly class SettingReader implements Tool
{
    public function key(): string
    {
        return 'reader';
    }

    public function reads(): array
    {
        return [Placing::class, Selecting::class];
    }

    public function settings(Ratify $Ratify): array
    {
        return [];
    }
}
