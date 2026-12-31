<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;
use Zerotoprod\Ratify\NamesSymbols;

/** Parameters with the attributes come in this order, in each method that is written in it. One without any of them is not asked. */
final readonly class OrderParametersBy implements Expectation, NamesSymbols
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
        return [Kind::Class_, Kind::Enum, Kind::Trait_];
    }

    public function describe(): string
    {
        return 'order parameters by '.implode(', then ', $this->values);
    }
}
