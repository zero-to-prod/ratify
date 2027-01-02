<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;
use Zerotoprod\Ratify\NamesSymbols;
use Zerotoprod\Ratify\Reversible;

/** It has each of the attributes. */
final readonly class HaveAttributes implements NamesSymbols, Reversible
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

    public function reverse(): Expectation
    {
        return new NotHaveAttributes(...$this->values);
    }
}
