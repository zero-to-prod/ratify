<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Name;
use Zerotoprod\Ratify\NamesSymbols;

/**
 * It may use only these: namespaces, classes, functions, aliases and globs. A folder that may use itself is one of them. What PHP
 * itself declares is always allowed, which a tool that checks this has to see to.
 */
final readonly class UseOnly implements Expectation, NamesSymbols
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

    public static function appliesTo(): null
    {
        return null;
    }

    public function describe(): string
    {
        return $this->values === [] ? 'use nothing but itself' : 'use only '.self::joined($this->values);
    }
}
