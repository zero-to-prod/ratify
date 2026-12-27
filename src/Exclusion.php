<?php

namespace Zerotoprod\Ratify;

use JsonSerializable;

/** A setting of a tool that says what it leaves out, so that more of it is weaker. */
final readonly class Exclusion implements JsonSerializable
{
    /** @param  list<mixed>  $values */
    public function __construct(public array $values) {}

    /** @return array{exclusion: list<mixed>} */
    public function jsonSerialize(): array
    {
        return ['exclusion' => $this->values];
    }
}
