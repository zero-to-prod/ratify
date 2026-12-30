<?php

namespace Zerotoprod\Ratify;

/**
 * One declaration as written: names resolved, nothing looked up.
 *
 * @internal
 */
final readonly class Declaration
{
    /**
     * @param  list<string>  $extends
     * @param  list<string>  $implements
     * @param  list<string>  $traits
     * @param  list<string>  $attributes
     * @param  list<MethodDeclaration>  $methods
     */
    public function __construct(
        public ?string $class,         // null: anonymous
        public Kind $kind,
        public int $line,
        public ?string $backing = null,
        public array $extends = [],
        public array $implements = [],
        public array $traits = [],
        public array $attributes = [],
        public bool $isStringable = false, // declares __toString()
        public bool $final = false,
        public bool $readonly = false,
        public array $methods = [],
    ) {}
}
