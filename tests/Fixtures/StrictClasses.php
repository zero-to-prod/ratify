<?php

namespace Tests\Fixtures;

use BackedEnum;
use Exception;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\Extending;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\WhenUsing;

/** A preset for two tools, of which a project may have one. */
final readonly class StrictClasses implements Preset
{
    public function __construct(private BackedEnum|string $namespace) {}

    public function define(): array
    {
        return [
            new CheckerRule('checker.strict'),
            new EveryClass(
                new AllOf(new In($this->namespace), new Extending(Exception::class)),
                must: new HaveSuffix('Exception'),
                because: 'A catch reads better.',
                name: 'exceptions.suffix',
                mayMatchNothing: true, // a preset cannot know whether the project has any
            ),
            // Only for a project that has this tool. Its classes may not be installed, so they are named within the closure.
            new WhenUsing(Formatter::class, fn (): array => [new FormatterRule('imports.sorted')]),
        ];
    }
}
