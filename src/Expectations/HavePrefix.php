<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;

/** Its name begins with this. */
final readonly class HavePrefix implements Expectation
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
        return $Other instanceof self && ! str_starts_with($this->value, $Other->value) && ! str_starts_with($Other->value, $this->value);
    }
}
