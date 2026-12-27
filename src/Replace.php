<?php

namespace Zerotoprod\Ratify;

/**
 * Takes the place of what a preset brings, by type and key, and says why. Of a ClassesIn it takes only the slots that it names, in `must` or in
 * `needNot`, and the rest of the preset's stays. An EveryClass it replaces as a whole, with its `mayAutoFix`. It is refused when no preset brings it.
 */
final readonly class Replace
{
    public function __construct(public Contribution $with, public string $because) {}
}
