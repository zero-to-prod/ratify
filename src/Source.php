<?php

namespace Zerotoprod\Ratify;

use Symfony\Component\Finder\Finder;

/** Where the classes of a project are, as Composer has it: a folder for each namespace. The longest one that fits answers. */
final readonly class Source
{
    /** @var array<string, string> folder from the root, by namespace */
    public array $roots;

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
     *
     * @internal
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

    /** @return list<string> every PHP file, from the root */
    public function files(): array
    {
        $files = [];

        foreach ($this->roots as $path) {
            if (! is_dir("$this->root/$path")) {
                continue;
            }

            foreach (Finder::create()->files()->name('*.php')->in("$this->root/$path") as $File) {
                $files[] = ltrim("$path/".str_replace('\\', '/', $File->getRelativePathname()), '/');
            }
        }

        $files = array_values(array_unique($files));
        sort($files, SORT_STRING);

        return $files;
    }

    /** With a `/` before it, or '' when it is the folder. */
    private static function below(string $path, string $root): string
    {
        $below = ltrim(substr($path, strlen($root)), '/');

        return $below === '' ? '' : "/$below";
    }
}
