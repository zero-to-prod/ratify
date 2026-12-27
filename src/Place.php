<?php

namespace Zerotoprod\Ratify;

use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * Where something is off: a class, a namespace, or a path from the root. What is in a namespace of `namespaces` is one of the first
 * two, and matches by the name of a class. Anything else is a path.
 *
 * @internal
 */
final readonly class Place
{
    /** Its path, with `*` for each `<Name>`. For a class, without `.php`. */
    private string $path;

    private bool $isName;

    public function __construct(public string $name, private Source $Source)
    {
        $path = $Source->pathOf($name);
        $this->isName = $path !== null;
        $this->path = $path === null ? self::path($name) : Folder::pattern($path);
    }

    /** Whether a path is another, or in it. The root is ''. */
    public static function isWithin(string $path, string $folder): bool
    {
        return $folder === '' || $folder === '.' || $path === $folder || str_starts_with($path, "$folder/");
    }

    /** Whether a path says itself where it is, and not from where. */
    public static function isAbsolute(string $path): bool
    {
        return preg_match('/^(?:[\\\\\/]|[a-z]:)/i', $path) === 1;
    }

    /** A path as it may be written, from the root. */
    public static function path(string $path): string
    {
        return rtrim(str_starts_with($path, './') ? substr($path, 2) : $path, '/');
    }

    public function has(Subject $Subject): bool
    {
        if (! $this->isName) {
            return $this->hasPath($Subject->path);
        }

        return $Subject->class !== null && self::names($this->name, $Subject->class);
    }

    /** Whether a class has the name, or is below it. */
    public static function names(string $name, string $class): bool
    {
        return Pattern::match($name, $class) !== null || Pattern::match($name, $class, isBelow: true) !== null;
    }

    /** By path alone, as for a file that has several classes. */
    public function hasPath(string $path): bool
    {
        $regex = str_replace('\*', '[^\/]*', preg_quote($this->path, '/'));

        return preg_match("/^$regex(?:\/|$)/D", $path) === 1 || ($this->isName && preg_match("/^$regex\.php$/D", $path) === 1);
    }

    /** @return array<string, string|null> what is there, by path from the root, with the class when it is one */
    public function found(): array
    {
        $found = [];

        foreach (glob("{$this->Source->root}/$this->path", $this->isName ? GLOB_ONLYDIR : 0) ?: [] as $path) {
            $found[$this->relative($path)] = null;
        }

        foreach ($this->isName ? glob("{$this->Source->root}/$this->path.php") ?: [] : [] as $path) {
            $found[$this->relative($path)] = $this->Source->classOf($this->relative($path));
        }

        return $found;
    }

    private function relative(string $path): string
    {
        return substr($path, strlen("{$this->Source->root}/"));
    }
}
