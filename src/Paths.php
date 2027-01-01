<?php

namespace Zerotoprod\Ratify;

/** Where a tool looks, for its looksAt(): files or folders from the root, and those of them that it skips. So that every tool takes the same path for the same place. */
final readonly class Paths
{
    /** @var list<string> */
    private array $inPaths;

    /** @var list<string> */
    private array $skipPaths;

    /**
     * @param  list<string>  $in  '' or '.' is the root
     * @param  list<string>  $skipping
     */
    public function __construct(public array $in, public array $skipping = [])
    {
        $this->inPaths = array_map(Place::path(...), $in);
        $this->skipPaths = array_map(Place::path(...), $skipping);
    }

    /** @param  string  $path  a file, from the root */
    public function contains(string $path): bool
    {
        $within = false;

        foreach ($this->inPaths as $folder) {
            if (Place::isWithin($path, $folder)) {
                $within = true;
                break;
            }
        }

        if (! $within) {
            return false;
        }

        return array_all($this->skipPaths, fn (string $folder): bool => ! Place::isWithin($path, $folder));
    }

    /** @return array{in: list<string>, skipping: Exclusion} for its settings() */
    public function settings(): array
    {
        return ['in' => $this->in, 'skipping' => new Exclusion($this->skipping)];
    }
}
