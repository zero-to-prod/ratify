<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It is of the kind, and an enum may have to be backed by `string` or `int` too. */
final readonly class IsKind implements Expectation
{
    use HoldsValue;

    public function __construct(public Kind $value, public ?string $backing = null) {}

    public static function kinds(): null
    {
        return null;
    }

    public function contradicts(Expectation $Other): bool
    {
        return ($Other instanceof self && ($Other->value !== $this->value || ($Other->backing !== null && $this->backing !== null && $Other->backing !== $this->backing)))
            || ($Other instanceof MayNotBeKind && in_array($this->value, $Other->values, true));
    }
}
