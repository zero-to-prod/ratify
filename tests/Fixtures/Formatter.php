<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\Plugin;
use Zerotoprod\Ratify\WritesFiles;

/** A tool that cannot read PHP. */
final readonly class Formatter implements Plugin, WritesFiles
{
    /** @param  list<string>  $exclude */
    public function __construct(private array $exclude = []) {}

    public function name(): string
    {
        return 'formatter';
    }

    public function jsonSerialize(): array
    {
        return ['exclude' => $this->exclude];
    }

    public function exclusions(): array
    {
        return ['exclude'];
    }

    public function files(Architecture $Architecture): array
    {
        return ['formatter.json' => json_encode([...$this->exclude, ...$Architecture->planted], JSON_THROW_ON_ERROR)];
    }
}
