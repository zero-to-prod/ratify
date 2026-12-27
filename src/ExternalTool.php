<?php

namespace Zerotoprod\Ratify;

/**
 * A tool that is said by what it checks and where it looks, and needs no class of its own. One that is not in PHP reads the JSON, where its
 * rows are those that have its name in `tools`. An adapter that is in PHP finds it with Ratify::tool() or read(), and asks with checks() or
 * checksFor().
 */
final readonly class ExternalTool implements Adapter
{
    private Paths $Paths;

    /**
     * @param  list<class-string<Expectation>>  $supports
     * @param  list<string>  $paths  files or folders, from the root
     * @param  list<string>  $skip
     */
    public function __construct(private string $name, private array $supports, array $paths, array $skip = [])
    {
        $this->Paths = new Paths($paths, $skip);
    }

    public function key(): string
    {
        return $this->name;
    }

    public function reads(): array
    {
        return [];
    }

    public function supports(Expectation $Expectation, Ratify $Ratify): bool
    {
        return in_array($Expectation::class, $this->supports, true);
    }

    public function reaches(string $path): bool
    {
        return $this->Paths->reach($path);
    }

    public function settings(Ratify $Ratify): array
    {
        $supports = array_map(fn (string $class): string => $class::name(), $this->supports);
        sort($supports, SORT_STRING);

        return ['supports' => $supports, ...$this->Paths->settings()];
    }

    /**
     * What is wrong with it by itself.
     *
     * @internal
     *
     * @return list<string>
     */
    public function mistakes(): array
    {
        $unknown = array_filter($this->supports, fn (string $class): bool => ! is_subclass_of($class, Expectation::class));
        $absolute = array_filter([...$this->Paths->paths, ...$this->Paths->skip], Place::isAbsolute(...));

        return [
            ...array_values(array_map(fn (string $class): string => "The tool $this->name supports $class, which is not an expectation.", $unknown)),
            ...array_values(array_map(fn (string $path): string => "The tool $this->name looks in $path. Give it from the root.", $absolute)),
        ];
    }
}
