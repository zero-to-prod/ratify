<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Preset;

/** Brings another that is the same, by way of a preset. */
final readonly class Loop implements Preset
{
    public function define(): array
    {
        return [new Bundle([new self])];
    }
}
