<?php

namespace Tests\Fixtures;

use JsonSerializable;
use Zerotoprod\Ratify\NamesPlaces;

/** A setting that is about places. */
final readonly class Placing implements JsonSerializable, NamesPlaces
{
    /** @param  list<string>  $places */
    public function __construct(private array $places, private string $name = 'placing') {}

    public function key(): string
    {
        return $this->name;
    }

    public function places(): array
    {
        return $this->places;
    }

    /** @return list<string> what tells it from another */
    public function jsonSerialize(): array
    {
        return $this->places;
    }
}
