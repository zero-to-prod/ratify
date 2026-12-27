<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\ForTool;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Replace;

/** Brings what it is told. The name tells two apart. */
final readonly class Bundle implements Preset
{
    /** @param  list<Contribution|Preset|ForTool|Replace|Omit>  $define */
    public function __construct(private array $define = [], public string $name = '') {}

    public function define(): array
    {
        return $this->define;
    }
}
