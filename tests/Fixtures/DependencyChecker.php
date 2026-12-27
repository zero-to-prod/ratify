<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Checker;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\Ratify;

/** A tool that takes a configuration, and finds the classes itself. */
final readonly class DependencyChecker implements Checker
{
    /** @param  list<string>  $in */
    public function __construct(private array $in) {}

    public function key(): string
    {
        return 'dependencies';
    }

    public function reads(): array
    {
        return [];
    }

    public function canCheck(Expectation $Expectation, Ratify $Ratify): bool
    {
        return $Expectation instanceof UseOnly;
    }

    public function looksAt(string $path): bool
    {
        return array_any($this->in, fn (string $folder): bool => str_starts_with($path, "$folder/"));
    }

    public function settings(Ratify $Ratify): array
    {
        return ['in' => $this->in];
    }

    /** @return array<string, list<list<string>>> what each class may use, one list for each rule */
    public function configuration(Ratify $Ratify): array
    {
        $configuration = [];

        foreach ($Ratify->allChecksFor($this)->requirements as $Requirement) {
            if ($Requirement->Expectation instanceof UseOnly) {
                $configuration[(string) $Requirement->Subject->class][] = $Requirement->Expectation->values;
            }
        }

        return $configuration;
    }
}
