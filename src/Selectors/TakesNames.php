<?php

namespace Zerotoprod\Ratify\Selectors;

use BackedEnum;
use InvalidArgumentException;

/**
 * A selector by some names, under the key that its `key` constant gives.
 *
 * @internal
 */
trait TakesNames
{
    /** @var list<string> */
    private readonly array $names;

    /** @throws InvalidArgumentException when given nothing */
    public function __construct(BackedEnum|string ...$names)
    {
        $names !== [] || throw new InvalidArgumentException(self::class.' needs a name.');
        $names = array_unique(array_map(fn (BackedEnum|string $name): string => trim($name instanceof BackedEnum ? (string) $name->value : $name, '\\'), $names));
        sort($names, SORT_STRING);
        $this->names = $names;
    }

    public function mentions(): array
    {
        return Pattern::mentions(...$this->names);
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
        return [self::key => $this->names];
    }
}
