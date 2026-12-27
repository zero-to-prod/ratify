<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Exclusion;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Tool;
use Zerotoprod\Ratify\WritesFiles;

/** A tool that cannot read PHP. */
final readonly class Formatter implements Tool, WritesFiles
{
    /** @param  list<string>  $exclude */
    public function __construct(private array $exclude = [], private string $name = 'formatter', private string $path = 'formatter.json') {}

    public function key(): string
    {
        return $this->name;
    }

    public function settings(Ratify $Ratify): array
    {
        return ['exclude' => new Exclusion($this->exclude)];
    }

    public function reads(): array
    {
        return [FormatterRule::class];
    }

    public function files(Ratify $Ratify): array
    {
        return [$this->path => json_encode([...$this->exclude, ...$Ratify->skipping], JSON_THROW_ON_ERROR)];
    }
}
