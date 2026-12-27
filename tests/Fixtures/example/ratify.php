<?php

use Acme\Handlers\Handler;
use Acme\Integrations\Google\Read\BatchCall;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\DependencyChecker;
use Tests\Fixtures\Layer;
use Tests\Fixtures\StrictClasses;
use Zerotoprod\Ratify\Covers;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\LacksSuffix;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Without;

return new Ratify(
    root: __DIR__,
    define: [
        // What the classes of a folder are held to. For each expectation, the nearest folder wins.
        new Shape(Layer::rules, [new IsFinal, new IsReadonly, new HasSuffix('Rule')], because: 'A rule is a value.'),
        new Shape('Acme\Integrations', new MayUse('Acme\Integrations', 'Psr\Http')),
        new Shape(
            'Acme\Integrations\<System>\Read',
            // A folder that may use itself says so.
            [new IsFinal, new MayUse('Acme\Integrations\<System>\Read', 'Acme\Integrations\<System>\<System>Client')],
            // Given back to the folder above, for a reason. It may still use only what Acme\Integrations may.
            except: new Except(BatchCall::class, because: 'It reads from two systems.', of: MayUse::class),
        ),
        // Switches off what a folder above asks.
        new Shape('Acme\Rules\Legacy', without: new Without([IsReadonly::class, HasSuffix::class], because: 'It is older than the rule.')),
        // The folders that are accounted for, whatever is asked of them. A file anywhere else is reported.
        new Covers([Layer::rules, 'Acme\Integrations', 'Acme\Handlers', 'Acme\Generated', 'Acme\Tests']),

        // What a folder cannot say. A rule only adds, and an Exemption has to name it. A string or case as the selector means In.
        new Rule(
            'handlers.suffix',
            new AllOf(new Implementing(Handler::class), new Not(new In('Acme\Tests'))),
            new HasSuffix('Handler'),
            because: 'The router finds them by name.',
        ),
        new Rule('rules.only-here', new Not(new In(Layer::rules)), new LacksSuffix('Rule'), because: 'The name says where it is.'),

        // What is off, where, and why. Of this definition, or of a tool.
        new Exemption(IsFinal::class, in: OpenRule::class, because: 'Others extend it.'),
        new Exemption('checker.strict', in: ['src/Generated', Layer::rules], because: 'Written by a generator.'),

        // The tools, what they read, and presets.
        new Checker(paths: ['src', 'tests']),
        new DependencyChecker(paths: ['src']),
        new StrictClasses('Acme'),
        // Takes the place of what a preset brings. Without this, two that differ are refused.
        new Replace(new CheckerRule('checker.strict', ['level' => 2]), because: 'The older code is not ready for more.'),
    ],
    source: ['Acme' => 'src', 'Acme\Tests' => 'tests'],
    planted: ['tests/Fixtures'],
);
