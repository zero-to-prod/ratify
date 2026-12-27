<?php

namespace Tests\Fixtures;

use JsonSerializable;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\SelectsClasses;

/** A setting that selects. */
final readonly class Selecting implements JsonSerializable, SelectsClasses
{
    public function __construct(private Selector $Selector, private string $name = 'pure') {}

    public function key(): string
    {
        return $this->name;
    }

    public function selectors(): array
    {
        return [$this->Selector];
    }

    /** @return list<Selector> */
    public function jsonSerialize(): array
    {
        return $this->selectors();
    }
}
