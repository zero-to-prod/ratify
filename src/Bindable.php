<?php

namespace Zerotoprod\Ratify;

use JsonSerializable;

/**
 * Holds names in which `<Name>` stands for what is not yet said. HoldsData answers it.
 *
 * @internal
 */
interface Bindable extends JsonSerializable
{
    /** @return list<string> every <Name> written in it, without the brackets, each once */
    public function mentions(): array;

    /** @param  array<string, string>  $captures  by name; other names stay as written */
    public function bind(array $captures): static;
}
