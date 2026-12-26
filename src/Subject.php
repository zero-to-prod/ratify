<?php

namespace Zerotoprod\Ratify;

/** A declaration of a file, with all that is above it, or a file that declares nothing. */
final readonly class Subject
{
    /**
     * @param  list<string>  $parents  every class above
     * @param  list<string>  $interfaces  at any depth, with those PHP adds; for an interface, those it extends
     * @param  list<string>  $traits  of the class, its parents and their traits
     * @param  list<string>  $attributes  written on this declaration only
     * @param  list<string>  $unresolved  ancestors that nothing was found for, so the three lists may be short
     */
    public function __construct(
        public string $path,           // from the root, with `/`; '' when it has no file
        public ?string $class = null,  // null: no declaration, or an anonymous class
        public ?Kind $kind = null,     // null: no declaration
        public ?int $line = null,
        public ?string $backing = null, // 'string' or 'int', of a backed enum
        public array $parents = [],
        public array $interfaces = [],
        public array $traits = [],
        public array $attributes = [],
        public array $unresolved = [],
    ) {}
}
