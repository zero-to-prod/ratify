<?php

namespace Zerotoprod\Ratify;

use BackedEnum;

/** Leaves out what a preset brings, and says why. It is refused when no preset brings it. */
final readonly class Omit
{
    public string $key;

    /**
     * @param  class-string<Contribution>  $type
     * @param  BackedEnum|string  $key  its key(). For a ClassesIn, its folder
     */
    public function __construct(public string $type, BackedEnum|string $key, public string $because)
    {
        $this->key = $type === ClassesIn::class ? Folder::pattern(Name::of($key)) : Name::of($key);
    }
}
