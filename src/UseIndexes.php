<?php

namespace Zerotoprod\Ratify;

use Symfony\Component\Finder\Finder;

/**
 * The use indexes of one definition, by the scope that was asked for, and what they found on disk.
 *
 * @internal
 */
final class UseIndexes
{
    /** @var array<string, UseIndex> */
    private array $indexes = [];

    public function __construct(
        private readonly string $root,
        private readonly Source $Source,
        private readonly ParsedFileCache $Parsed,
    ) {}

    /**
     * @param  list<string>|null  $paths  more files or folders, from the root or absolute
     *
     * @throws UnreadableFile when one of them is not there
     */
    public function get(?array $paths): UseIndex
    {
        $extra = [];

        foreach ($paths ?? [] as $path) {
            $extra[] = FilePath::absolute($path, $this->root);
        }

        $extra = array_values(array_unique($extra));
        sort($extra, SORT_STRING);
        $key = implode("\0", $extra);

        if (isset($this->indexes[$key])) {
            return $this->indexes[$key];
        }

        $files = [];

        foreach ($this->Source->roots as $path) {
            $path = self::normalized($path);
            $full = $path === '' ? $this->root : "$this->root/$path";

            if (is_file($full)) {
                $files[FilePath::absolute($full)] = true;

                continue;
            }

            if (! is_dir($full)) {
                continue;
            }

            foreach ($this->Source->cache()->phpFilesIn($path, includeHidden: true) as $relative) {
                $files[FilePath::absolute("$this->root/$relative")] = true;
            }
        }

        foreach ($extra as $path) {
            if (is_file($path)) {
                $files[$path] = true;

                continue;
            }

            if (! is_dir($path)) {
                throw new UnreadableFile($path);
            }

            foreach (Finder::create()->files()->name('/\.php$/')->ignoreDotFiles(false)->sortByName()->in($path) as $File) {
                $files[FilePath::absolute($File->getPathname())] = true;
            }
        }

        $byPath = [];

        foreach (array_keys($files) as $file) {
            $byPath[FilePath::fromRoot($file, $this->root)] = $file;
        }

        ksort($byPath, SORT_STRING);
        $scanned = [];
        $uses = [];

        foreach ($byPath as $path => $file) {
            $Parsed = $this->Parsed->read($file);
            $scanned[] = $path;

            foreach ($Parsed->uses as $Use) {
                $uses[] = new UseSite($Use->name, $path, $Use->line, $Use->endLine, $Use->owner, $Use->namespace, $Use->node);
            }
        }

        return $this->indexes[$key] = new UseIndex($this->root, $scanned, $uses);
    }

    private static function normalized(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');

        return $path === '.' ? '' : (str_starts_with($path, './') ? substr($path, 2) : $path);
    }
}
