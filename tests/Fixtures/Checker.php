<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Adapter;
use Zerotoprod\Ratify\Exclusion;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\LacksSuffix;
use Zerotoprod\Ratify\OwnsRules;
use Zerotoprod\Ratify\Ratify;

/** A tool that visits one class at a time, has rules of its own, and takes new checks. ChecksClasses is what runs in it. */
final readonly class Checker implements Adapter, OwnsRules
{
    /**
     * @param  list<string>  $paths
     * @param  list<string>  $skip
     */
    public function __construct(private array $paths, private array $skip = []) {}

    public function key(): string
    {
        return 'checker';
    }

    public function reads(): array
    {
        return [CheckerRule::class, CheckerCheck::class];
    }

    public function supports(Expectation $Expectation, Ratify $Ratify): bool
    {
        return in_array($Expectation::class, [IsFinal::class, IsReadonly::class, HasSuffix::class, LacksSuffix::class], true)
            || array_any($Ratify->read(CheckerCheck::class), fn (CheckerCheck $CheckerCheck): bool => $CheckerCheck->checks() === $Expectation::class);
    }

    public function reaches(string $path): bool
    {
        return array_any($this->paths, fn (string $folder): bool => str_starts_with($path, "$folder/"))
            && ! array_any($this->skip, fn (string $folder): bool => str_starts_with($path, "$folder/"));
    }

    public function owns(string $rule, Ratify $Ratify): bool
    {
        return array_any($Ratify->read(CheckerRule::class), fn (CheckerRule $CheckerRule): bool => $CheckerRule->key() === $rule);
    }

    public function settings(Ratify $Ratify): array
    {
        return [
            'paths' => $this->paths,
            'skip' => new Exclusion($this->skip),
        ];
    }
}
