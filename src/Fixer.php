<?php

namespace Zerotoprod\Ratify;

/**
 * A tool that changes code to what is asked, and does not report what it leaves. So it never counts as one that checks, and is
 * beside Checker for that reason. A tool that does both is both. It is given what to fix by Ratify::fixesFor().
 */
interface Fixer extends Tool
{
    /**
     * Whether it can fix this. It may still pass over a class that it cannot change safely. It is asked while the definition is
     * being made, as Checker::canCheck() is.
     */
    public function canFix(Expectation $Expectation, Ratify $Ratify): bool;

    /** Whether it looks at this file, given from the root. */
    public function looksAt(string $path): bool;
}
