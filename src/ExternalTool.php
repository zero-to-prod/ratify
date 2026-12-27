<?php

namespace Zerotoprod\Ratify;

/**
 * A tool that is said by what it checks and where it looks, and needs no class of its own. One that is not in PHP reads the JSON, where its
 * rows are those that have its name in `tools`. An adapter that is in PHP finds it with Ratify::tool(), and asks with allChecksFor() or
 * checksFor().
 */
final readonly class ExternalTool implements Checker
{
    private Paths $Paths;

    /**
     * @param  list<class-string<Expectation>>  $checks
     * @param  list<string>  $in  files or folders, from the root
     * @param  list<string>  $skipping
     */
    public function __construct(private string $name, private array $checks, array $in, array $skipping = [])
    {
        $this->Paths = new Paths($in, $skipping);
    }

    public function key(): string
    {
        return $this->name;
    }

    public function reads(): array
    {
        return [];
    }

    public function canCheck(Expectation $Expectation, Ratify $Ratify): bool
    {
        return in_array($Expectation::class, $this->checks, true);
    }

    public function looksAt(string $path): bool
    {
        return $this->Paths->contains($path);
    }

    public function settings(Ratify $Ratify): array
    {
        $checks = array_map(fn (string $class): string => $class::name(), $this->checks);
        sort($checks, SORT_STRING);

        return ['checks' => $checks, ...$this->Paths->settings()];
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
        $unknown = array_filter($this->checks, fn (string $class): bool => ! is_subclass_of($class, Expectation::class));
        $absolute = array_filter([...$this->Paths->in, ...$this->Paths->skipping], Place::isAbsolute(...));

        return [
            ...array_values(array_map(fn (string $class): string => "The tool $this->name checks $class, which is not an expectation.", $unknown)),
            ...array_values(array_map(fn (string $path): string => "The tool $this->name looks in $path. Give it from the root.", $absolute)),
        ];
    }
}
