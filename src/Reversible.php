<?php

namespace Zerotoprod\Ratify;

/** An expectation that has an opposite, which is what the classes outside a folder must meet when the folder has it as `onlyHere`. */
interface Reversible extends Expectation
{
    /** What the classes outside the folder must meet: the opposite of this, as a NotX is of an X. */
    public function reverse(): Expectation;
}
