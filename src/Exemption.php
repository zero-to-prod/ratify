<?php

namespace Zerotoprod\Ratify;

use BackedEnum;

/** Rules that are off somewhere, for every tool that has one of them. */
final readonly class Exemption
{
    /**
     * @param  non-empty-list<string>  $rules  each by the name that its plugin owns
     * @param  non-empty-list<BackedEnum|string>  $in  folders by their case, classes, or paths from the root
     * @param  non-empty-string  $because
     * @param  bool  $mayBeUnused  whether there may be nothing to ignore, for a tool that otherwise reports an exemption with nothing to ignore
     */
    public function __construct(public array $rules, public array $in, public string $because, public bool $mayBeUnused = false) {}
}
