<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\WhenUsing;

/** Brings what it is told. The name tells two apart. */
final readonly class Bundle implements Preset
{
    /** @param  list<Contribution|Preset|WhenUsing|Replace|Omit>  $define */
    public function __construct(private array $define = [], public string $name = '') {}

    public function define(): array
    {
        return $this->define;
    }
}
