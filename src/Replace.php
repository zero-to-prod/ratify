<?php

namespace Zerotoprod\Ratify;

/**
 * Takes the place of what a preset brings, by type and key, and says why. Of a Shape it takes only the slots that it names, in `expect` or in
 * `without`, and the rest of the preset's stays. A Rule it replaces as a whole, with its `fix`. It is refused when no preset brings it.
 */
final readonly class Replace
{
    public function __construct(public Contribution $With, public string $because) {}
}
