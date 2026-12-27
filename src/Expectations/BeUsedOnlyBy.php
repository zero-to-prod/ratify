<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Name;

/** Nothing but these may use it. With none, nothing may. */
final readonly class BeUsedOnlyBy implements Expectation
{
    use HoldsValue;

    /** @var list<string> */
    public array $values;

    /** @param  BackedEnum|string|array<BackedEnum|string>  ...$values  one by one, or as a list */
    public function __construct(UnitEnum|string|array ...$values)
    {
        $this->values = Name::all($values);
    }

    public static function appliesTo(): null
    {
        return null;
    }

    public function describe(): string
    {
        return $this->values === [] ? 'be used by nothing else' : 'be used only by '.self::joined($this->values);
    }
}
