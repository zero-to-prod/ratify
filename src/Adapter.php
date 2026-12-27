<?php

namespace Zerotoprod\Ratify;

/** A tool that checks what is asked of classes. It is given that by Ratify::checks() and checksFor(). */
interface Adapter extends Tool
{
    /**
     * Whether it checks this. It is asked while the definition is being made, so of that it may use read() and nothing else, and
     * its answer may not depend on the files.
     */
    public function supports(Expectation $Expectation, Ratify $Ratify): bool;

    /** Whether it looks at this file, given from the root. What is asked where no tool looks is a problem. */
    public function reaches(string $path): bool;
}
