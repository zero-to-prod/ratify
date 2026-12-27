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
        $regex = self::regex($this->path);
        // A namespace means a folder whatever its case, as has() and found() do, and a path only as it is spelled.
        $flags = $this->isName ? 'Di' : 'D';

        return preg_match("/^$regex(?:\/|$)/$flags", $path) === 1 || ($this->isName && preg_match("/^$regex\.php$/$flags", $path) === 1);
    }

    /** @return array<string, string|null> what is there, by path from the root as it is spelled, with the class when it is one */
    public function found(): array
    {
        // A namespace starts at its folder as `namespaces` has it, and only what comes after is looked for.
        $base = $this->isName ? $this->Source->roots[(string) $this->Source->rootOf($this->name)] : '';
        $below = ltrim(substr($this->path, strlen($base)), '/');

        if ($below === '') {
            return is_dir("{$this->Source->root}/$base") ? [$base => null] : [];
        }

        $segments = explode('/', $below);
        $last = (string) array_pop($segments);
        $folders = [$base];

        foreach ($segments as $segment) {
            $folders = $this->listed($folders, $segment);
        }

        $found = [];

        foreach ($this->listed($folders, $last) as $path) {
            if (! $this->isName || is_dir("{$this->Source->root}/$path")) {
                $found[$path] = null;
            }
        }

        foreach ($this->isName ? $this->listed($folders, "$last.php") : [] as $path) {
            $found[$path] = $this->Source->classOf($path);
        }

        return $found;
    }

    /**
     * The disk is not asked whether a name is there, as one that ignores case says yes to any.
     *
     * @param  list<string>  $folders  from the root
     * @return list<string> what these have that the segment means
     */
    private function listed(array $folders, string $segment): array
    {
        $regex = '/^'.self::regex($segment).($this->isName ? '$/Di' : '$/D');
        $listed = [];

        foreach ($folders as $folder) {
            $path = rtrim("{$this->Source->root}/$folder", '/');

            foreach (is_dir($path) ? scandir($path) ?: [] : [] as $entry) {
                // What is hidden is meant only by a segment that is too.
                if (preg_match($regex, $entry) === 1 && ($entry[0] !== '.' || str_starts_with($segment, '.'))) {
                    $listed[] = ltrim("$folder/$entry", '/');
                }
            }
        }

        return $listed;
    }

    /** With `*` for any part of one segment. */
    private static function regex(string $path): string
    {
        return str_replace('\*', '[^\/]*', preg_quote($path, '/'));
    }
}
