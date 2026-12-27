<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;

/** It extends the class, at any depth. With null, it extends nothing. */
final readonly class MustExtend implements Expectation
{
    use HoldsValue;

    public ?string $value;

    /** @param  BackedEnum|string|null  $value */
    public function __construct(UnitEnum|string|null $value)
    {
        $this->value = $value === null ? null : Name::of($value);
    }

    public static function kinds(): array
    {
        return [Kind::Class_];
    }

    public function contradicts(Expectation $Other): bool
    {
        return ($Other instanceof self && ($Other->value === null) !== ($this->value === null))
            || ($Other instanceof MayNotExtend && $this->value !== null && in_array(strtolower($this->value), array_map(strtolower(...), $Other->values), true));
    }

    /** @return array<string, string|null> with null and not true, as that is what it was given */
    public function jsonSerialize(): array
    {
        return [self::name() => $this->value];
    }
}
