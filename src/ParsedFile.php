<?php

namespace Zerotoprod\Ratify;

/**
 * What one file declares and uses, from one parse.
 *
 * @internal
 */
final readonly class ParsedFile
{
    /**
     * @param  list<Declaration>  $declarations
     * @param  list<UseSite>  $uses
     * @param  list<string>  $functions  the names of the functions declared in the file
     * @param  array<string, list<array{name: string, method: string, trait: string|null, visibility: 'public'|'protected'|'private'|null}>>  $traitAdaptations  by lowercased class name
     * @param  bool  $isWhole  false: it has no uses, and nothing that is in a method
     */
    public function __construct(
        public array $declarations,
        public array $uses,
        public array $functions = [],
        public array $traitAdaptations = [],
        public bool $isWhole = true,
    ) {}
}
