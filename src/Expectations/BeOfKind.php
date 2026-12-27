<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;

/** It is of the kind, and an enum may have to be backed by `string` or `int` too. */
final readonly class BeOfKind implements Expectation
{
    use HoldsValue;

    public function __construct(public Kind $value, public ?string $backedBy = null) {}

    public static function appliesTo(): null
    {
        return null;
    }

    public function contradicts(Expectation $Other): bool
    {
        return ($Other instanceof self && ($Other->value !== $this->value || ($Other->backedBy !== null && $this->backedBy !== null && $Other->backedBy !== $this->backedBy)))
            || ($Other instanceof NotBeOfKind && in_array($this->value, $Other->values, true));
    }

    public function describe(): string
    {
        return "be of kind {$this->value->value}".($this->backedBy === null ? '' : ", backed by $this->backedBy");
    }
}
