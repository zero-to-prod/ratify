<?php

namespace Zerotoprod\Ratify;

/**
 * One method as written in a declaration, with its visibility and its return type as resolved source.
 *
 * @internal
 */
final readonly class MethodDeclaration
{
    /**
     * @param  'public'|'protected'|'private'  $visibility
     * @param  string|null  $return  the resolved type as written; null when there is none
     */
    public function __construct(
        public string $name,
        public string $visibility = 'public',
        public ?string $return = null,
    ) {}
}
