<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Contribution;

/** A rule for Formatter to read. */
final readonly class FormatterRule implements Contribution
{
    public function __construct(private string $name) {}

    public function key(): string
    {
        return $this->name;
    }
}
