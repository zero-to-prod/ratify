<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Selector;

/**
 * A selector made of others, so that a definition can look at each. For one of your own, return an AllOf, AnyOf and Not from a function.
 *
 * @internal
 */
interface HoldsSelectors extends Selector
{
    /** @return list<Selector> */
    public function selectors(): array;
}
