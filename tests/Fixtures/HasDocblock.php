<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HoldsValue;
use Zerotoprod\Ratify\Kind;

/** An expectation from outside the package. */
final readonly class HasDocblock implements Expectation
{
    use HoldsValue;

    public function __construct(public string $tag) {}

    public static function name(): string
    {
        return 'checker.docblock';
    }

    public static function appliesTo(): array
    {
        return Kind::cases();
    }
}
