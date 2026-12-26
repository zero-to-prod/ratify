<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\EnforcesShapes;
use Zerotoprod\Ratify\MustAgree;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Tool;

/** A tool that holds classes to shapes, and checks no rules. */
final readonly class ShapeChecker implements EnforcesShapes, Tool
{
    use MustAgree;

    public function plugins(): array
    {
        return [];
    }

    public function key(): string
    {
        return 'shape-checker';
    }

    public function reads(): array
    {
        return [Shape::class];
    }

    public function settings(Architecture $Architecture): array
    {
        return [];
    }

    public function exclusions(): array
    {
        return [];
    }

    public function checks(): array
    {
        return ['final'];
    }

    public function fixes(): array
    {
        return [];
    }
}
