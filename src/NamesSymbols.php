<?php

namespace Zerotoprod\Ratify;

/** An expectation that names classes, namespaces or functions, so that one which is not there is a problem and not silence. */
interface NamesSymbols extends Expectation
{
    /** @return list<string> those that have to be there, unless they are outside the namespaces of the project or have a pattern */
    public function symbols(): array;
}
