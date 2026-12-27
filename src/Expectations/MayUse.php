<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Name;

/**
 * It may use only these: namespaces, classes, functions, aliases and globs. A folder that may use itself is one of them. What PHP
 * itself declares is always allowed, which a tool that checks this has to see to.
 */
final readonly class MayUse implements Expectation
{
    use HoldsValue;

    /** @var list<string> */
    public array $values;

    /** @param  BackedEnum|string|array<BackedEnum|string>  ...$values  one by one, or as a list */
    public function __construct(UnitEnum|string|array ...$values)
    {
        $this->values = Name::all($values);
    }

    public static function kinds(): null
    {
        return null;
    }
}
