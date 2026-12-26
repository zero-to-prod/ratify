<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\MustAgree;
use Zerotoprod\Ratify\Tool;
use Zerotoprod\Ratify\WritesFiles;

/** A tool that cannot read PHP. */
final readonly class Formatter implements Tool, WritesFiles
{
    use MustAgree;

    /** @param  list<string>  $exclude */
    public function __construct(private array $exclude = []) {}

    public function plugins(): array
    {
        return [];
    }

    public function key(): string
    {
        return 'formatter';
    }

    public function settings(Architecture $Architecture): array
    {
        return ['exclude' => $this->exclude];
    }

    public function reads(): array
    {
        return [];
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
