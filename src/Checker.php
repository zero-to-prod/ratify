<?php

namespace Zerotoprod\Ratify;

/** A tool that checks what is asked of classes. It is given that by Ratify::allChecksFor() and checksFor(). */
interface Checker extends Tool
{
    /**
     * Whether it checks this. It is asked while the definition is being made, so of that it may use all() and nothing else, and
     * its answer may not depend on the files.
     */
    public function canCheck(Expectation $Expectation, Ratify $Ratify): bool;

    /** Whether it looks at this file, given from the root. What is asked where no tool looks is a problem. */
    public function looksAt(string $path): bool;
}
