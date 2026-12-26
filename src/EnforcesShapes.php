<?php

namespace Zerotoprod\Ratify;

/** For a tool that holds classes to the shapes. */
interface EnforcesShapes
{
    /** @return list<string> the options of a shape that fail when they do not hold */
    public function checks(): array;

    /** @return list<string> the options of a shape that it writes */
    public function fixes(): array;
}
