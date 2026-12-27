<?php

namespace Zerotoprod\Ratify;

/** A setting that holds selectors, which are checked as those of an EveryClass are. */
interface SelectsClasses extends Contribution
{
    /** @return list<Selector> those that have to mean something */
    public function selectors(): array;
}
