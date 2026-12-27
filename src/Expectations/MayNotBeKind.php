<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It is of none of the kinds. */
final readonly class MayNotBeKind implements Expectation
{
    use HoldsValue;

    /** @var list<Kind> */
    public array $values;

    /** @param  Kind|list<Kind>  ...$values  one by one, or as a list */
    public function __construct(Kind|array ...$values)
    {
        $this->values = array_merge([], ...array_map(fn (Kind|array $value): array => is_array($value) ? $value : [$value], array_values($values)));
    }

    public static function kinds(): null
    {
        return null;
    }
}
