<?php

namespace Zerotoprod\Ratify;

/** For a tool whose rules an exemption may name. */
interface OwnsRules
{
    /** A question and not a list, as the rules of a tool are not a closed set. Those that were given are in the set of the definition. */
    public function owns(string $rule, Architecture $Architecture): bool;
}
