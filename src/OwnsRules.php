<?php

namespace Zerotoprod\Ratify;

/** For a tool with rules of its own, which an exemption may name. Ratify::disabledRulesFor() says where they are off. */
interface OwnsRules extends Tool
{
    /** A question and not a list, as the rules of a tool are not a closed set. Those that were given are in the set of the definition. */
    public function owns(string $rule, Ratify $Ratify): bool;
}
