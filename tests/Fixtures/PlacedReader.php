<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\LooksAt;
use Zerotoprod\Ratify\Paths;
use Zerotoprod\Ratify\Ratify;

/** A tool that reads settings, and only some folders. */
final readonly class PlacedReader implements LooksAt
{
    /**
     * @param  list<string>  $in
     * @param  list<string>  $skipping
     */
    public function __construct(private array $in, private array $skipping = []) {}

    public function key(): string
    {
        return 'placed';
    }

    public function reads(): array
    {
        return [Placing::class];
    }

    public function looksAt(string $path): bool
    {
        return new Paths($this->in, $this->skipping)->contains($path);
    }

    public function settings(Ratify $Ratify): array
    {
        return new Paths($this->in, $this->skipping)->settings();
    }
}
