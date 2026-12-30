<?php

namespace Zerotoprod\Ratify;

/**
 * One name or language expression that a file uses.
 *
 * @internal
 */
final readonly class UseSite
{
    /**
     * @param  string  $name  resolved symbol or expression name, without a leading `\`
     * @param  string  $path  a path as the reader was given it; the index puts it from the root
     * @param  int  $line  the line it starts on
     * @param  int  $endLine  the line it ends on
     * @param  string|null  $owner  the class or function declaration that contains it, when one does
     * @param  string|null  $namespace  the namespace it is in; null: the global namespace
     * @param  class-string|null  $node  the syntax tree node for an expression site; null for a name
     */
    public function __construct(
        public string $name,
        public string $path,
        public int $line,
        public int $endLine,
        public ?string $owner,
        public ?string $namespace,
        public ?string $node = null,
    ) {}
}
