<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** What the other does not mean. */
final readonly class Not implements Selector
{
    public function __construct(private Selector $Selector) {}

    public function mentions(): array
    {
        return $this->Selector->mentions();
    }

    public function captures(): array
    {
        return [];
    }

    public function bind(array $captures): static
    {
        return new self($this->Selector->bind($captures));
    }

    public function match(Subject $Subject): ?array
    {
        return $this->Selector->match($Subject) === null ? [] : null;
    }

    /** @return array{not: mixed} */
    public function jsonSerialize(): array
    {
        return ['not' => $this->Selector->jsonSerialize()];
    }
}
