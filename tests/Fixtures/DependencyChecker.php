<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Adapter;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Ratify;

/** A tool that takes a configuration, and finds the classes itself. */
final readonly class DependencyChecker implements Adapter
{
    /** @param  list<string>  $paths */
    public function __construct(private array $paths) {}

    public function key(): string
    {
        return 'dependencies';
    }

    public function reads(): array
    {
        return [];
    }

    public function supports(Expectation $Expectation, Ratify $Ratify): bool
    {
        return $Expectation instanceof MayUse;
    }

    public function reaches(string $path): bool
    {
        return array_any($this->paths, fn (string $folder): bool => str_starts_with($path, "$folder/"));
    }

    public function settings(Ratify $Ratify): array
    {
        return ['paths' => $this->paths];
    }

    /** @return array<string, list<list<string>>> what each class may use, one list for each rule */
    public function configuration(Ratify $Ratify): array
    {
        $configuration = [];

        foreach ($Ratify->checks($this)->bounds as $Bound) {
            if ($Bound->Expectation instanceof MayUse) {
                $configuration[(string) $Bound->Subject->class][] = $Bound->Expectation->values;
            }
        }

        return $configuration;
    }
}
