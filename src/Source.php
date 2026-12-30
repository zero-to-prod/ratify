<?php

namespace Zerotoprod\Ratify;

/** Where the classes of a project are, as Composer has it: a folder for each namespace. The longest one that fits answers. */
final readonly class Source
{
    /** @var array<string, string> folder from the root, by namespace */
    public array $roots;

    private SourceCache $cache;

    /**
     * @internal
     *
     * @param  array<string, string>  $roots  folder by namespace
     */
    public function __construct(public string $root, array $roots)
    {
        $trimmed = [];

        foreach ($roots as $namespace => $path) {
            $path = trim(str_replace('\\', '/', $path), '/');
            $trimmed[trim($namespace, '\\')] = str_starts_with($path, './') ? substr($path, 2) : $path;
        }

        $this->roots = $trimmed;
        $this->cache = new SourceCache($this->root, $this->roots);
    }

    /** @internal */
    public function cache(): SourceCache
    {
        return $this->cache;
    }

    /**
     * Where a namespace is, or a class without its `.php`, from the root. null when it is in none of these.
     *
     * @internal
     */
    public function pathOf(string $namespace): ?string
    {
        $root = $this->rootOf($namespace);

        return $root === null ? null : ltrim($this->roots[$root].str_replace('\\', '/', substr($namespace, strlen($root))), '/');
    }

    /**
     * What a file is named for, whether or not it declares that, or the namespace of a folder. null when it is in none of these.
     */
    public function classOf(string $path): ?string
    {
        $found = null;

        foreach ($this->roots as $namespace => $root) {
            if (Place::isWithin($path, $root) && ($found === null || strlen($root) > strlen($this->roots[$found]))) {
                $found = $namespace;
            }
        }

        return $found === null ? null : $found.str_replace('/', '\\', (string) preg_replace('/\.php$/i', '', self::below($path, $this->roots[$found])));
    }

    /**
     * The namespace of these that another is in.
     *
     * @internal
     */
    public function rootOf(string $namespace): ?string
    {
        $roots = array_filter(array_keys($this->roots), fn (string $root): bool => $namespace === $root || str_starts_with($namespace, "$root\\"));
        usort($roots, fn (string $one, string $other): int => strlen($other) <=> strlen($one));

        return $roots[0] ?? null;
    }

    /**
     * The folders and files under the root in which the classes of a namespace pattern may be. null when that cannot be said,
     * and every root has to be read.
     *
     * @internal
     *
     * @return list<string>|null
     */
    public function pathsForFolder(string $folder): ?array
    {
        $segments = [];

        foreach (explode('\\', $folder) as $segment) {
            if (str_contains($segment, '<') || str_contains($segment, '*')) {
                break;
            }

            $segments[] = $segment;
        }

        $prefix = implode('\\', $segments);

        if ($prefix === '') {
            return null;
        }

        $paths = [];
        $mapped = false;

        foreach ($this->roots as $namespace => $root) {
            $namespace = trim((string) $namespace, '\\');

            if ($prefix === $namespace || str_starts_with($prefix, "$namespace\\")) {
                $mapped = true;

                if (! is_dir("$this->root/$root")) {
                    continue;
                }

                $suffix = $prefix === $namespace ? '' : substr($prefix, strlen($namespace) + 1);
                $relative = ltrim(($root === '' ? '' : $root).($suffix === '' ? '' : '/'.str_replace('\\', '/', $suffix)), '/');
                $resolved = $this->existingPath($relative);
                $resolved === null || $paths[] = $resolved;

                continue;
            }

            if (str_starts_with($namespace, "$prefix\\")) {
                $mapped = true;
                is_dir("$this->root/$root") && $paths[] = $root;
            }
        }

        if (! $mapped) {
            return null;
        }

        $paths = array_values(array_unique($paths));
        sort($paths, SORT_STRING);

        return $paths;
    }

    /** The path of one that is there, as the disk spells it. */
    private function existingPath(string $relative): ?string
    {
        $path = '';

        foreach (array_filter(explode('/', trim($relative, '/')), fn (string $segment): bool => $segment !== '') as $segment) {
            $found = array_find($this->cache->entries($path), fn (string $entry): bool => $entry !== '.' && $entry !== '..' && strcasecmp($entry, $segment) === 0);

            if ($found === null) {
                return null;
            }

            $path = $path === '' ? $found : "$path/$found";
        }

        $full = $path === '' ? $this->root : "$this->root/$path";

        return is_dir($full) ? $path : null;
    }

    /** @return list<string> every PHP file, from the root */
    public function files(): array
    {
        return $this->cache->files();
    }

    /** With a `/` before it, or '' when it is the folder. */
    private static function below(string $path, string $root): string
    {
        $below = ltrim(substr($path, strlen($root)), '/');

        return $below === '' ? '' : "/$below";
    }
}
