<?php

namespace Zerotoprod\Ratify;

/** A tool that does not read every file. One that reads settings which name places, and checks no expectation, says so with this. */
interface LooksAt extends Tool
{
    /** Whether it looks at this file, given from the root. What is asked, or named, where no tool looks is a problem. */
    public function looksAt(string $path): bool;
}
