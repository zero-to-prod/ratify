<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\EnforcesShapes;
use Zerotoprod\Ratify\OwnsRules;
use Zerotoprod\Ratify\Plugin;

/** A tool that holds classes to shapes, and has rules that can be off. */
final readonly class Checker implements EnforcesShapes, OwnsRules, Plugin
{
    /**
     * @param  list<string>  $paths
     * @param  list<string>  $skip
     * @param  list<string>  $roots
     */
    public function __construct(private array $paths, private array $skip = [], private array $roots = []) {}

    public function name(): string
    {
        return 'checker';
    }

    public function jsonSerialize(): array
    {
        return ['paths' => $this->paths, 'skip' => $this->skip, 'roots' => $this->roots];
    }

    public function exclusions(): array
    {
        return ['skip'];
    }

    public function owns(string $rule): bool
    {
        return in_array($rule, ['checker.final', 'checker.suffix'], true);
    }

    public function checks(): array
    {
        return ['final', 'suffix', 'mayUse'];
    }

    public function fixes(): array
    {
        return [];
    }
}
