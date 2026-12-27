<?php

namespace Zerotoprod\Ratify;

/** Something wrong with the definition, and not with the code, that only a look at the project shows. */
final readonly class Problem
{
    public function __construct(public ProblemKind $kind, public string $about, public string $message) {}
}
