<?php

namespace Zerotoprod\Ratify;

/** A declaration of a file, with all that is above it, or a file that declares nothing. A tool may make one of what it has parsed. */
final readonly class Subject
{
    public string $path;

    public ?string $class;

    /**
     * A list that is null was not said, which is not the same as empty, and asking for it by its method then throws.
     *
     * @param  string  $path  from the root, with `/`; '' when it has no file. A tool may give an absolute one to checksFor()
     * @param  string|null  $class  null: no declaration, or an anonymous class
     * @param  Kind|null  $kind  null: no declaration
     * @param  string|null  $backing  `string` or `int`, of a backed enum
     * @param  list<string>|null  $parents  every class above
     * @param  list<string>|null  $interfaces  at any depth, with those PHP adds; for an interface, those it extends
     * @param  list<string>|null  $traits  of the class, its parents and their traits
     * @param  list<string>|null  $attributes  written on this declaration only
     * @param  list<string>|null  $unresolved  ancestors that nothing was found for, so the lists may be short
     */
    public function __construct(
        string $path,
        ?string $class = null,
        public ?Kind $kind = null,
        public ?int $line = null,
        public ?string $backing = null,
        private ?array $parents = null,
        private ?array $interfaces = null,
        private ?array $traits = null,
        private ?array $attributes = null,
        private ?array $unresolved = null,
    ) {
        $this->path = str_replace('\\', '/', $path);
        $this->class = $class === null ? null : ltrim($class, '\\');
    }

    /**
     * @return list<string>
     *
     * @throws IncompleteSubject
     */
    public function parents(): array
    {
        return $this->parents ?? throw new IncompleteSubject($this, 'parents');
    }

    /**
     * @return list<string>
     *
     * @throws IncompleteSubject
     */
    public function interfaces(): array
    {
        return $this->interfaces ?? throw new IncompleteSubject($this, 'interfaces');
    }

    /**
     * @return list<string>
     *
     * @throws IncompleteSubject
     */
    public function traits(): array
    {
        return $this->traits ?? throw new IncompleteSubject($this, 'traits');
    }

    /**
     * @return list<string>
     *
     * @throws IncompleteSubject
     */
    public function attributes(): array
    {
        return $this->attributes ?? throw new IncompleteSubject($this, 'attributes');
    }

    /**
     * @return list<string>
     *
     * @throws IncompleteSubject
     */
    public function unresolved(): array
    {
        return $this->unresolved ?? throw new IncompleteSubject($this, 'unresolved');
    }

    /**
     * The same in another place.
     *
     * @internal
     */
    public function at(string $path): self
    {
        return new self($path, $this->class, $this->kind, $this->line, $this->backing, $this->parents, $this->interfaces, $this->traits, $this->attributes, $this->unresolved);
    }
}
