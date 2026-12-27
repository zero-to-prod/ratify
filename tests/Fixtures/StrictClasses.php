<?php

namespace Tests\Fixtures;

use BackedEnum;
use Exception;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\ForTool;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\Extending;
use Zerotoprod\Ratify\Selectors\In;

/** A preset for two tools, of which a project may have one. */
final readonly class StrictClasses implements Preset
{
    public function __construct(private BackedEnum|string $namespace) {}

    public function define(): array
    {
        return [
            new CheckerRule('checker.strict'),
            new Rule(
                'exceptions.suffix',
                new AllOf(new In($this->namespace), new Extending(Exception::class)),
                new HasSuffix('Exception'),
                because: 'A catch reads better.',
                optional: true, // a preset cannot know whether the project has any
            ),
            // Only for a project that has this tool. Its classes may not be installed, so they are named within the closure.
            new ForTool(Formatter::class, fn (): array => [new FormatterRule('imports.sorted')]),
        ];
    }
}
