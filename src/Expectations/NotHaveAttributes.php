<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;
use Zerotoprod\Ratify\NamesSymbols;

/** It has none of the attributes. */
final readonly class NotHaveAttributes implements Expectation, NamesSymbols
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
        return Kind::cases();
    }
}
