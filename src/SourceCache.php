<?php

namespace Zerotoprod\Ratify;

use Closure;

/**
 * What one source has found on disk, for as long as it is asked.
 *
 * @internal
 */
final class SourceCache
{
    /** @var list<string> which directories Symfony Finder leaves out, whatever it is told of hidden files */
    private const array vcs = ['.svn', '_svn', 'CVS', '_darcs', '.arch-params', '.monotone', '.bzr', '.git', '.hg'];

    /** @var array<string, list<string>> */
    private array $entries = [];

    /** @var array<string, list<string>> */
    private array $phpFiles = [];

    /** @var array<string, array<string, string|null>> */
    private array $found = [];

    /** @var array<string, string> */
    private array $regex = [];

    /** @var list<string>|null */
    private ?array $files = null;

    /** @param  array<string, string>  $roots  folder from the root, by namespace */
    public function __construct(private readonly string $root, private readonly array $roots = []) {}

    /** @return list<string> every PHP file of the roots, from the root */
    public function files(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        $files = [];

        foreach ($this->roots as $path) {
            if (is_dir("$this->root/$path")) {
                array_push($files, ...$this->phpFilesIn($path));
            }
        }

        $files = array_values(array_unique($files));
        sort($files, SORT_STRING);

        return $this->files = $files;
    }

    /**
     * The entries of one folder, as scandir has them.
     *
     * @return list<string>
     */
    public function entries(string $relativeFolder): array
    {
        if (isset($this->entries[$relativeFolder])) {
            return $this->entries[$relativeFolder];
        }

        $path = rtrim("$this->root/$relativeFolder", '/');

        if (! is_dir($path)) {
            return $this->entries[$relativeFolder] = [];
        }

        return $this->entries[$relativeFolder] = scandir($path) ?: [];
    }

    /**
     * @return list<string> every PHP file below one path, from the root
     */
    public function phpFilesIn(string $relativePath, bool $includeHidden = false): array
    {
        $key = ($includeHidden ? 'hidden:' : 'visible:').$relativePath;

        if (isset($this->phpFiles[$key])) {
            return $this->phpFiles[$key];
        }

        $files = [];

        foreach ($this->entries($relativePath) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = ltrim("$relativePath/$entry", '/');
            $full = "$this->root/$path";

            if (is_dir($full) && ! is_link($full)) {
                if (in_array($entry, self::vcs, true) || (! $includeHidden && str_starts_with($entry, '.'))) {
                    continue;
                }

                array_push($files, ...$this->phpFilesIn($path, $includeHidden));
            } elseif (! is_dir($full) && str_ends_with($entry, '.php') && ($includeHidden || ! str_starts_with($entry, '.')) && (! is_link($full) || is_file($full))) {
                $files[] = $path;
            }
        }

        return $this->phpFiles[$key] = $files;
    }

    /**
     * @param  Closure(): array<string, string|null>  $find
     * @return array<string, string|null>
     */
    public function found(string $name, Closure $find): array
    {
        return $this->found[$name] ??= $find();
    }

    /** With `*` for any part of one segment. */
    public function regex(string $path, bool $isName): string
    {
        return $this->regex[($isName ? 'name:' : 'path:').$path] ??= str_replace('\*', '[^\/]*', preg_quote($path, '/'));
    }
}
