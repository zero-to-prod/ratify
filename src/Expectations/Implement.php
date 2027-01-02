<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;
use Zerotoprod\Ratify\NamesSymbols;
use Zerotoprod\Ratify\Reversible;

/** It implements each of the interfaces, which are one slot: a nearer folder takes the place of all. An interface does so by extending it. */
final readonly class Implement implements NamesSymbols, Reversible
{
    use HoldsValue;

    /** @var list<string> */
    public array $values;

    /** @param  BackedEnum|string|array<BackedEnum|string>  ...$values  one by one, or as a list */
    public function __construct(UnitEnum|string|array ...$values)
    {
        $this->values = Name::all($values);
    }

    public function symbols(): array
    {
        return $this->values;
    }

    public static function appliesTo(): array
    {
        return [Kind::Class_, Kind::Enum, Kind::Interface_];
    }

    public function contradicts(Expectation $Other): bool
    {
        return $Other instanceof NotImplement && array_intersect(array_map(strtolower(...), $Other->values), array_map(strtolower(...), $this->values)) !== [];
    }

    public function reverse(): Expectation
    {
        return new NotImplement(...$this->values);
    }
}
