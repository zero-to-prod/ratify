<?php

namespace Zerotoprod\Ratify;

/** A rule of a tool that is off in one place. */
final readonly class DisabledRule
{
    /**
     * @param  string  $path  a file or folder, from the root
     * @param  string|null  $class  when it is off for this class, and not for all of the path
     * @param  bool  $mayChangeNothing  whether there may be nothing to ignore
     */
    public function __construct(public string $rule, public string $path, public ?string $class, public string $because, public bool $mayChangeNothing) {}
}
