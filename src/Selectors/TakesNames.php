<?php

namespace Zerotoprod\Ratify\Selectors;

use BackedEnum;
use Zerotoprod\Ratify\Name;

/**
 * A selector by some names. One without any is held, and refused by the definition that has it.
 *
 * @internal
 */
trait TakesNames
{
    /** @var list<string> */
    private readonly array $names;

    /** @var list<string> */
    private readonly array $mentioned;

    public function __construct(BackedEnum|string ...$names)
    {
        $names = array_unique(Name::all($names));
        sort($names, SORT_STRING);
        $this->names = $names;
        $this->mentioned = Pattern::mentions(...$names);
    }

    public function mentions(): array
    {
        return $this->mentioned;
    }

    public function bind(array $captures): static
    {
        $replace = [];

        foreach ($captures as $name => $value) {
            $replace["<$name>"] = $value;
        }

        return new self(...array_map(fn (string $name): string => strtr($name, $replace), $this->names));
    }

    /** @return array<string, list<string>> */
    public function jsonSerialize(): array
    {
        return [self::name() => $this->names];
    }
}
