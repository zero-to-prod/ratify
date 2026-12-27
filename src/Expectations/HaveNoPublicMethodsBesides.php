<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;

/**
 * It has no public method that is not one of these, written in it or inherited, and a constructor is one. What PHP gives every enum does not
 * count. Their case does not matter.
 */
final readonly class HaveNoPublicMethodsBesides implements Expectation
{
    use HoldsValue;

    /** @var list<string> */
    public array $values;

    /** @param  BackedEnum|string|array<BackedEnum|string>  ...$values  one by one, or as a list */
    public function __construct(UnitEnum|string|array ...$values)
    {
        $this->values = Name::all($values);
    }

    public static function appliesTo(): array
    {
        return Kind::cases();
    }

    public function describe(): string
    {
        return $this->values === [] ? 'have no public methods' : 'have no public methods besides '.self::joined($this->values);
    }
}
