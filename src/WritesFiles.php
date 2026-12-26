<?php

namespace Zerotoprod\Ratify;

/** For a tool that cannot read PHP. Architecture::files() has what every such tool wants written, and the project writes it. */
interface WritesFiles
{
    /** @return array<string, string> contents by path from the root */
    public function files(Architecture $Architecture): array;
}
