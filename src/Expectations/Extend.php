<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;
use Zerotoprod\Ratify\NamesSymbols;
use Zerotoprod\Ratify\Reversible;

/** It extends the class, at any depth. For one that may extend no class there is ExtendNothing. */
final readonly class Extend implements NamesSymbols, Reversible
{
    use HoldsValue;

    public string $value;

    /** @param  BackedEnum|string  $value */
    public function __construct(UnitEnum|string $value)
    {
        $this->value = Name::of($value);
    }

    public function symbols(): array
    {
        return [$this->value];
    }

    public static function appliesTo(): array
    {
        return [Kind::Class_];
    }

    public function contradicts(Expectation $Other): bool
    {
        return $Other instanceof ExtendNothing
            || ($Other instanceof NotExtend && in_array(strtolower($this->value), array_map(strtolower(...), $Other->values), true));
    }

    public function reverse(): Expectation
    {
        return new NotExtend($this->value);
    }
}
