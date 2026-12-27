<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Expectation;

/** What a project gives StyleChecker, so that it can check HasDocblock. */
final readonly class DocblockCheck implements CheckerCheck
{
    public function key(): string
    {
        return 'docblock';
    }

    public function checks(): string
    {
        return HasDocblock::class;
    }

    public function isBroken(Expectation $Expectation, string|false $docblock): bool
    {
        return $Expectation instanceof HasDocblock && ! str_contains((string) $docblock, "@$Expectation->tag");
    }
}
