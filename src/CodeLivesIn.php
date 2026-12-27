<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use JsonSerializable;

/** Folders that are accounted for, whatever is asked of them. A file in none is a problem, and without any CodeLivesIn nothing is said of that. */
final readonly class CodeLivesIn implements JsonSerializable
{
    /** @var list<string> */
    public array $folders;

    /** @var list<string> */
    public array $eachContaining;

    /**
     * @param  BackedEnum|string|list<BackedEnum|string>  $folders
     * @param  string|list<string>  $eachContaining  short names of classes that must be in each of them
     * @param  bool  $includingSubfolders  whether the folders below are accounted for too
     * @param  bool  $mayBeMissing  whether it may be missing, or have no classes
     */
    public function __construct(BackedEnum|string|array $folders, string|array $eachContaining = [], public bool $includingSubfolders = true, public bool $mayBeMissing = false)
    {
        $this->folders = Name::all($folders);
        $this->eachContaining = Name::all($eachContaining);
    }

    /** @return array{eachContaining: list<string>, includingSubfolders: bool, mayBeMissing: bool} */
    public function jsonSerialize(): array
    {
        return ['eachContaining' => $this->eachContaining, 'includingSubfolders' => $this->includingSubfolders, 'mayBeMissing' => $this->mayBeMissing];
    }
}
