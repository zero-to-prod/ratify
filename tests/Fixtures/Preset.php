<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Plugin;

/** Only brings others. */
final readonly class Preset implements Plugin
{
    /** @param  list<Plugin>  $plugins */
    public function __construct(private array $plugins = []) {}

    public function plugins(): array
    {
        return $this->plugins;
    }
}
