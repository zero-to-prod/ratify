<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Plugin;

/** Brings another that is the same, by way of a preset. */
final readonly class Loop implements Plugin
{
    public function plugins(): array
    {
        return [new Preset([new self])];
    }
}
