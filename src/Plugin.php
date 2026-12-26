<?php

namespace Zerotoprod\Ratify;

use JsonSerializable;

/** A tool that architecture.php configures. What it can do beyond having a name is an interface of its own. */
interface Plugin extends JsonSerializable
{
    /** What errors call it. */
    public function name(): string;

    /** @return array<string, mixed> its settings, by name, to show what a change does */
    public function jsonSerialize(): array;

    /** @return list<string> the settings that say what it leaves out, so that more of them is weaker */
    public function exclusions(): array;
}
