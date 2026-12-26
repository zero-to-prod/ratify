<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\Layer;
use Tests\Fixtures\Preset;
use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\Exemption;

return new Architecture(
    root: __DIR__,
    layers: Layer::class,
    namespace: 'Acme',
    path: 'src',
    shapes: [
        'Acme\Actions' => ['final' => true, 'suffix' => 'Action'],
        Layer::rules->value => ['final' => true, 'suffix' => 'Rule', 'except' => ['final' => [OpenRule::class]]],
        Layer::calls->value => ['suffix' => 'Call', 'mayUse' => ['Acme\Integrations\<System>\<System>Client', Layer::rules]],
    ],
    planted: ['planted'],
    exemptions: [new Exemption(['checker.final', 'checker.suffix'], in: [Layer::calls, OpenRule::class], because: 'A trial.')],
    plugins: [new Checker(['src'], skip: ['src/Actions'], roots: [__DIR__.'/src']), new Formatter(['planted']), new Preset([new CheckerRule('checker.final'), new CheckerRule('checker.suffix', ['strict' => true])])],
);
