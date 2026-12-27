<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use JsonSerializable;

/** Folders that are accounted for, whatever is asked of them. A file in none is a problem, and without any Covers nothing is said of that. */
final readonly class Covers implements JsonSerializable
{
    /** @var list<string> */
    public array $folders;

    /** @var list<string> */
    public array $classes;

    /**
     * @param  BackedEnum|string|list<BackedEnum|string>  $folders
     * @param  bool  $below  whether the folders below are accounted for too
     * @param  bool  $optional  whether it may be missing, or have no classes
     * @param  string|list<string>  $classes  short names that must be in each of them
     */
    public function __construct(BackedEnum|string|array $folders, public bool $below = true, public bool $optional = false, string|array $classes = [])
    {
        $this->folders = Name::all($folders);
        $this->classes = Name::all($classes);
    }

    /** @return array{below: bool, optional: bool, classes: list<string>} */
    public function jsonSerialize(): array
    {
        return ['below' => $this->below, 'optional' => $this->optional, 'classes' => $this->classes];
    }
}
