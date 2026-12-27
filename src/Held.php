<?php

namespace Zerotoprod\Ratify;

/**
 * What a folder says of one slot.
 *
 * @internal
 */
final readonly class Held
{
    /**
     * @param  Expectation|null  $Expectation  null: it is not asked here
     * @param  array<string, string>  $except  why each class or folder is given back to the folder above
     * @param  non-empty-list<list<Preset>>  $paths  who says so
     * @param  non-empty-list<list<Preset>>  $exceptBy  who says what is excepted
     * @param  bool  $mayBeMissing  whether the folder need not be there
     * @param  bool  $mayBeUnused  whether it may switch nothing off, when it is not asked here
     */
    public function __construct(
        public string $folder,
        public string $slot,
        public ?Expectation $Expectation,
        public ?string $because,
        public bool $fix,
        public array $except,
        public array $paths,
        public array $exceptBy,
        public bool $mayBeMissing = false,
        public bool $mayBeUnused = false,
    ) {}

    public function name(): string
    {
        return "$this->folder.".($this->Expectation === null ? $this->slot : $this->Expectation::name());
    }

    /** Whether two ask the same of the classes that are in both. What they except is another matter. */
    public function agrees(self $Other): bool
    {
        if ($this->Expectation === null || $Other->Expectation === null) {
            return $this->Expectation === $Other->Expectation;
        }

        return Values::agree(Folder::placed($this->folder, $this->Expectation), Folder::placed($Other->folder, $Other->Expectation));
    }

    /** Whether two for the same folders give back the same. */
    public function exceptsAs(self $Other): bool
    {
        $of = function (self $Held): array {
            $names = array_map(fn (string $name): string => strtr($name, Folder::places($Held->folder)), array_keys($Held->except));
            sort($names, SORT_STRING);

            return $names;
        };

        return $of($this) === $of($Other);
    }

    /** The same without one of what it excepts. */
    public function including(string $name): self
    {
        return new self($this->folder, $this->slot, $this->Expectation, $this->because, $this->fix, array_diff_key($this->except, [$name => true]), $this->paths, $this->exceptBy);
    }

    public function isOfDefinition(): bool
    {
        return in_array([], $this->paths, true);
    }

    public function isExceptOfDefinition(): bool
    {
        return in_array([], $this->exceptBy, true);
    }
}
