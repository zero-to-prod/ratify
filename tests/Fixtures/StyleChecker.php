<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Checker;
use Zerotoprod\Ratify\Exclusion;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\OwnsRules;
use Zerotoprod\Ratify\Ratify;

/** A tool that visits one class at a time, has rules of its own, and takes new checks. ChecksClasses is what runs in it. */
final readonly class StyleChecker implements Checker, OwnsRules
{
    /**
     * @param  list<string>  $in
     * @param  list<string>  $skipping
     */
    public function __construct(private array $in, private array $skipping = []) {}

    public function key(): string
    {
        return 'checker';
    }

    public function reads(): array
    {
        return [CheckerRule::class, CheckerCheck::class];
    }

    public function canCheck(Expectation $Expectation, Ratify $Ratify): bool
    {
        return in_array($Expectation::class, [BeFinal::class, BeReadonly::class, HaveSuffix::class, NotHaveSuffix::class], true)
            || array_any($Ratify->all(CheckerCheck::class), fn (CheckerCheck $CheckerCheck): bool => $CheckerCheck->checks() === $Expectation::class);
    }

    public function looksAt(string $path): bool
    {
        return array_any($this->in, fn (string $folder): bool => str_starts_with($path, "$folder/"))
            && ! array_any($this->skipping, fn (string $folder): bool => str_starts_with($path, "$folder/"));
    }

    public function owns(string $rule, Ratify $Ratify): bool
    {
        return array_any($Ratify->all(CheckerRule::class), fn (CheckerRule $CheckerRule): bool => $CheckerRule->key() === $rule);
    }

    public function settings(Ratify $Ratify): array
    {
        return [
            'in' => $this->in,
            'skipping' => new Exclusion($this->skipping),
        ];
    }
}
