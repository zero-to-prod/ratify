<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It extends no class. It has the slot of Extend, so that a nearer folder can put one in the place of the other. */
final readonly class ExtendNothing implements Expectation
{
    use HoldsValue;

    public static function slot(): string
    {
        return Extend::slot();
    }

    public static function appliesTo(): array
    {
        return [Kind::Class_];
    }

    public function contradicts(Expectation $Other): bool
    {
        return $Other instanceof Extend;
    }
}
