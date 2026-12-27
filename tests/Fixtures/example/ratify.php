<?php

use Acme\Handlers\Handler;
use Acme\Integrations\Google\Read\BatchCall;
use Acme\Rules\OpenRule;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\DependencyChecker;
use Tests\Fixtures\Layer;
use Tests\Fixtures\StrictClasses;
use Tests\Fixtures\StyleChecker;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;

return new Ratify(
    root: __DIR__,
    define: [
        // What the classes of a folder are held to. For each expectation, the nearest folder wins.
        new ClassesIn(Layer::rules, must: [new BeFinal, new BeReadonly, new HaveSuffix('Rule')], because: 'A rule is a value.'),
        new ClassesIn('Acme\Integrations', must: new UseOnly('Acme\Integrations', 'Psr\Http')),
        new ClassesIn(
            'Acme\Integrations\<System>\Read',
            must: [new BeFinal, new UseOnly('Acme\Integrations\<System>\Read', 'Acme\Integrations\<System>\<System>Client')],
            except: new Except(BatchCall::class, from: UseOnly::class, because: 'It reads from two systems.'),
        ),
        // They need not meet what a folder above asks.
        new ClassesIn('Acme\Rules\Legacy', needNot: [BeReadonly::class, HaveSuffix::class], because: 'It is older than the rule.'),
        // The folders that are accounted for, whatever is asked of them. A file anywhere else is reported.
        new CodeLivesIn([Layer::rules, 'Acme\Integrations', 'Acme\Handlers', 'Acme\Generated', 'Acme\Tests']),

        // What a folder cannot say. It only adds, and an Exempt has to name it. A list of selectors means all of them.
        new EveryClass(
            [new Implementing(Handler::class), new Not(new In('Acme\Tests'))],
            must: new HaveSuffix('Handler'),
            because: 'The router finds them by name.',
            name: 'handlers.suffix',
        ),
        new EveryClass(new Not(new In(Layer::rules)), must: new NotHaveSuffix('Rule'), because: 'The name says where it is.', name: 'rules.only-here'),

        // Who is let off what, and why. Of this definition, or of a tool.
        new Exempt(OpenRule::class, from: BeFinal::class, because: 'Others extend it.'),
        new Exempt(['src/Generated', Layer::rules], from: 'checker.strict', because: 'Written by a generator.'),

        // The tools, what they read, and presets.
        new StyleChecker(in: ['src', 'tests']),
        new DependencyChecker(in: ['src']),
        new StrictClasses('Acme'),
        // Takes the place of what a preset brings. Without this, two that differ are refused.
        new Replace(with: new CheckerRule('checker.strict', ['level' => 2]), because: 'The older code is not ready for more.'),
    ],
    namespaces: ['Acme' => 'src', 'Acme\Tests' => 'tests'],
    skipping: ['tests/Fixtures'],
);
