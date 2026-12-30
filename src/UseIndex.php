<?php

namespace Zerotoprod\Ratify;

/**
 * What the files of a scope use, from one parse of each.
 *
 * @internal
 */
final readonly class UseIndex
{
    /** @var array<string, list<UseSite>> */
    private array $byPath;

    /**
     * @param  list<string>  $paths  the files scanned, from the root when it is in it, or as they are
     * @param  list<UseSite>  $uses  every site, in the order of the files and then of the source
     */
    public function __construct(private readonly string $root, private readonly array $paths, private readonly array $uses)
    {
        $byPath = [];

        foreach ($uses as $Use) {
            $byPath[$Use->path][] = $Use;
        }

        $this->byPath = $byPath;
    }

    /** @return list<string> */
    public function paths(): array
    {
        return $this->paths;
    }

    /** @return list<UseSite> */
    public function uses(): array
    {
        return $this->uses;
    }

    /** @return list<UseSite> */
    public function usesInFile(string $path): array
    {
        $path = FilePath::fromRoot(FilePath::absolute($path, $this->root), $this->root);

        return $this->byPath[$path] ?? [];
    }
}
