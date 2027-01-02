<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;
use Zerotoprod\Ratify\Reversible;

/** Its name ends with this. */
final readonly class HaveSuffix implements Reversible
{
    use HoldsValue;

    public string $value;

    /** @param  BackedEnum|string  $value */
    public function __construct(UnitEnum|string $value)
    {
        $this->value = Name::of($value);
    }

    public static function appliesTo(): array
    {
        return Kind::cases();
    }

    public function contradicts(Expectation $Other): bool
    {
        return ($Other instanceof self && ! str_ends_with($this->value, $Other->value) && ! str_ends_with($Other->value, $this->value))
            || ($Other instanceof NotHaveSuffix && array_any($Other->values, fn (string $suffix): bool => str_ends_with($this->value, $suffix)));
    }

    public function reverse(): Expectation
    {
        return new NotHaveSuffix($this->value);
    }
}
